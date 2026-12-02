<?php

namespace App\Support\Freemius;

use App\Enums\MembershipStatus;
use App\Enums\WorkspaceRole;
use App\Models\FreemiusPurchase;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which practice a Freemius license belongs to (docs/spec/07, "Tok kupovine"). One license
 * belongs to one practice, and a practice pays with one running license at a time
 * (FreemiusSync::apply checks both under a lock: 409). Four ways in:
 *
 * - the checkout in the app: the buyer's address at Freemius must be the owner's (422);
 * - the website's redirect after a purchase, claimed by a signed-in owner: its signature
 *   proves the purchase, whatever the address (422 without a valid one);
 * - the `license.created` webhook: the practice whose owner has the buyer's address,
 *   confirmed, and no running license — only when exactly one does;
 * - an owner confirming their address (Verified): a purchase still waiting for that address.
 *
 * Anything else stays an unclaimed purchase until one of these finds it, or until it is
 * pruned (`freemius.keep_days`).
 */
final class FreemiusPurchases
{
    public function __construct(
        private readonly FreemiusApi $api,
        private readonly FreemiusSync $sync,
    ) {}

    /** The overlay's `purchaseCompleted`: the owner's own purchase, checked at Freemius. */
    public function fromCheckout(Workspace $workspace, User $owner, int $licenseId): Workspace
    {
        $license = $this->fetch($licenseId);
        $email = FreemiusSync::email($this->api->user((int) ($license['user_id'] ?? 0))['email'] ?? null);

        if ($email === null || $email !== FreemiusSync::email($owner->email)) {
            throw BillingRefusal::because(BillingRefusal::EMAIL_MISMATCH);
        }

        return $this->sync->apply($license, $workspace, $email, 'checkout')
            ?? throw BillingRefusal::because(BillingRefusal::NOT_FOUND);
    }

    /**
     * The URL Freemius sent the buyer to after a purchase on the website, as the browser had
     * it. Only its signature and the license id are taken from it; the rest comes from the API.
     */
    public function fromRedirect(Workspace $workspace, string $url): Workspace
    {
        if (! FreemiusSignature::redirectIsValid($url)) {
            throw BillingRefusal::because(BillingRefusal::INVALID_SIGNATURE);
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $licenseId = is_scalar($query['license_id'] ?? null) ? (int) $query['license_id'] : 0;

        if ($licenseId <= 0) {
            throw BillingRefusal::because(BillingRefusal::NOT_FOUND);
        }

        return $this->sync->apply($this->fetch($licenseId), $workspace, via: 'claim')
            ?? throw BillingRefusal::because(BillingRefusal::NOT_FOUND);
    }

    /** `license.created`: a known license is synced; a new one goes to its buyer's practice if one is clear. */
    public function fromWebhook(int $licenseId): ?Workspace
    {
        $license = $this->api->license($licenseId);
        $known = FreemiusPurchase::query()->where('license_id', $licenseId)->whereNotNull('workspace_id')->exists()
            || Workspace::query()->where('freemius_license_id', $licenseId)->exists();

        if ($known || ! Freemius::acceptsEnvironment($license['environment'] ?? 0)) {
            return $this->sync->apply($license, via: 'webhook');
        }

        $email = FreemiusSync::email($this->api->user((int) ($license['user_id'] ?? 0))['email'] ?? null);
        $practice = self::live($license) ? $this->practiceOf($email) : null;

        if ($practice !== null) {
            try {
                return $this->sync->apply($license, $practice, $email, 'webhook');
            } catch (BillingRefusal) {
                // Taken in the meantime (a second license, a claim): it waits unclaimed.
            }
        }

        return $this->sync->apply($license, email: $email, via: 'webhook');
    }

    /**
     * An owner just confirmed their address: a website purchase made with it before they
     * registered (or confirmed) becomes their practice's plan, and the trial ends.
     */
    public function forVerifiedOwner(User $user): ?Workspace
    {
        $email = FreemiusSync::email($user->email);
        $practice = $this->practiceOf($email);

        if ($practice === null) {
            return null;
        }

        $waiting = self::waitingFor($email)->orderByDesc('id')->pluck('license_id');

        foreach ($waiting as $licenseId) {
            $license = $this->api->license((int) $licenseId);

            if (! self::live($license) || ! Freemius::acceptsEnvironment($license['environment'] ?? 0)) {
                continue;
            }

            try {
                return $this->sync->apply($license, $practice, $email, 'registration');
            } catch (BillingRefusal) {
                continue;
            }
        }

        return null;
    }

    /**
     * Purchases still waiting for this address.
     *
     * @return Builder<FreemiusPurchase>
     */
    public static function waitingFor(?string $email): Builder
    {
        return FreemiusPurchase::query()
            ->whereNull('workspace_id')
            ->where('email', (string) $email)
            ->when(! Freemius::sandbox(), fn (Builder $query) => $query->where('environment', '!=', Freemius::SANDBOX));
    }

    /**
     * The one practice whose active owner has this address, confirmed, and which pays with
     * no running license; null when there is none or more than one.
     */
    private function practiceOf(?string $email): ?Workspace
    {
        if ($email === null) {
            return null;
        }

        $practices = Workspace::query()
            ->whereHas('users', fn (Builder $query) => $query
                ->where('users.email', $email)
                ->whereNotNull('users.email_verified_at')
                ->where('workspace_user.role', WorkspaceRole::Owner->value)
                ->where('workspace_user.status', MembershipStatus::Active->value))
            ->get()
            ->reject(fn (Workspace $workspace) => FreemiusSync::runsOnLicense($workspace))
            ->values();

        return $practices->count() === 1 ? $practices->first() : null;
    }

    /**
     * The license as the API has it, or 422 for one it does not know (or one of the other
     * environment, which counts as unknown here).
     *
     * @return array<string, mixed>
     */
    private function fetch(int $licenseId): array
    {
        try {
            $license = $this->api->license($licenseId);
        } catch (FreemiusException $e) {
            throw $e->notFound() ? BillingRefusal::because(BillingRefusal::NOT_FOUND) : $e;
        }

        if (! Freemius::acceptsEnvironment($license['environment'] ?? 0)) {
            throw BillingRefusal::because(BillingRefusal::NOT_FOUND);
        }

        return $license;
    }

    /**
     * Still worth linking by address: not cancelled and not past its expiration.
     *
     * @param  array<string, mixed>  $license
     */
    private static function live(array $license): bool
    {
        $expiration = FreemiusSync::date($license['expiration'] ?? null);

        return ! ($license['is_cancelled'] ?? false) && ($expiration === null || $expiration->isAfter(CarbonImmutable::now()));
    }
}
