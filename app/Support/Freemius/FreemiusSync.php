<?php

namespace App\Support\Freemius;

use App\Actions\Workspaces\CancelPracticeDeletion;
use App\Enums\AuditEvent;
use App\Enums\MembershipStatus;
use App\Enums\Plan;
use App\Enums\SubscriptionStatus;
use App\Enums\WorkspaceRole;
use App\Models\FreemiusPurchase;
use App\Models\SubscriptionPayment;
use App\Models\Workspace;
use App\Notifications\PaymentFailed;
use App\Notifications\PracticeNowReadOnly;
use App\Support\Audit\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The only place that maps Freemius onto the practice's subscription (docs/spec/07, B2):
 * `plan`, `subscription_status`, `current_period_ends_at`, `grace_ends_at`, `expired_at`,
 * `billing_cycle`, the Freemius ids and `subscription_synced_at`. Freemius is asked every
 * time (the license and its subscription); a webhook or the browser only says which
 * license to ask about.
 *
 * | Freemius license                                     | subscription                  | practice                                                        |
 * |------------------------------------------------------|-------------------------------|-----------------------------------------------------------------|
 * | not cancelled, expiration null (given for good)      | —                             | active, no end                                                  |
 * | not cancelled, expiration ahead                      | renewing                      | active until the expiration (grace cleared)                     |
 * | not cancelled, expiration ahead                      | cancelled / none              | cancelled until the expiration                                  |
 * | not cancelled, expired                               | renewing (payment retried)    | past_due; grace kept, else now + grace_days (PaymentFailed once) |
 * | not cancelled, expired                               | cancelled / none              | expired since the expiration                                    |
 * | cancelled (dunning over, refund, by hand) or deleted | —                             | past_due while its grace runs, else expired from now            |
 *
 * A grace already over makes past_due expired at its end; a practice already read-only
 * keeps the moment it became so (the deletion schedule never moves). A license that would
 * end a running trial leaves the trial alone. Going from the trial or read-only to a plan
 * clears `expired_at` and the notices and cancels a deletion the sweep scheduled; going
 * read-only tells the owner once (PracticeNowReadOnly). Licenses of the sandbox count only
 * in sandbox mode; an unknown plan id changes nothing. Payments are copied after the state.
 */
final class FreemiusSync
{
    public function __construct(
        private readonly FreemiusApi $api,
        private readonly CurrentWorkspace $current,
        private readonly CancelPracticeDeletion $cancelDeletion,
    ) {}

    /**
     * Asks Freemius about the license and applies it — to `$into` (linking the license to
     * it), else to the practice whose current license it is. Returns that practice, or null
     * when only the purchase was remembered (nobody claimed it, an older license of a
     * practice, the other environment, an unknown plan).
     */
    public function license(int $licenseId, ?Workspace $into = null, string $via = 'sync'): ?Workspace
    {
        return $this->apply($this->api->license($licenseId), $into, via: $via);
    }

    /**
     * The same with the license already fetched (the purchase endpoints check it first).
     *
     * @param  array<string, mixed>  $license  as FreemiusApi::license() returns it
     * @param  string|null  $email  the buyer's address, when the caller already asked for it
     *
     * @throws BillingRefusal when `$into` may not take the license
     */
    public function apply(array $license, ?Workspace $into = null, ?string $email = null, string $via = 'sync'): ?Workspace
    {
        $licenseId = (int) $license['id'];

        if (! Freemius::acceptsEnvironment($license['environment'] ?? 0)) {
            Log::info('A Freemius license of the other environment was left alone.', ['license' => $licenseId]);

            return null;
        }

        $plan = Freemius::planFor($license['plan_id'] ?? null);

        if ($plan === null) {
            Log::warning('A Freemius license with an unknown plan was left alone.', ['license' => $licenseId, 'plan_id' => $license['plan_id'] ?? null]);

            if ($into !== null) {
                throw BillingRefusal::because(BillingRefusal::UNKNOWN_PLAN);
            }

            return null;
        }

        $subscription = $this->api->licenseSubscription($licenseId);
        $userId = isset($license['user_id']) ? (int) $license['user_id'] : null;

        $purchase = $this->remember($licenseId, $userId, $plan, (int) ($license['environment'] ?? 0), $email);

        // The address matters only while nobody claimed the purchase: it is how a website
        // purchase finds its practice. Asked for once.
        if ($into === null && $purchase->workspace_id === null && $purchase->email === null && $userId !== null) {
            $purchase->forceFill(['email' => self::email($this->api->user($userId)['email'] ?? null)])->save();
        }

        $facts = [
            'expiration' => self::date($license['expiration'] ?? null),
            'cancelled' => (bool) ($license['is_cancelled'] ?? false),
            'renewing' => $subscription !== null && filled($subscription['next_payment'] ?? null) && blank($subscription['canceled_at'] ?? null),
            'cycle' => $subscription !== null ? Freemius::cycle($subscription['billing_cycle'] ?? null) : null,
        ];

        $result = DB::transaction(function () use ($licenseId, $userId, $into, $plan, $facts) {
            $purchase = FreemiusPurchase::query()->where('license_id', $licenseId)->lockForUpdate()->firstOrFail();

            if ($into !== null) {
                $workspace = Workspace::query()->whereKey($into->getKey())->lockForUpdate()->firstOrFail();
                $this->guardLink($purchase, $workspace, $licenseId);

                $purchase->forceFill(['workspace_id' => $workspace->getKey(), 'claimed_at' => $purchase->claimed_at ?? now()])->save();
                $workspace->forceFill(['freemius_license_id' => $licenseId, 'freemius_user_id' => $userId ?? $workspace->freemius_user_id]);
            } else {
                $workspace = Workspace::query()->where('freemius_license_id', $licenseId)->lockForUpdate()->first();

                if ($workspace === null) {
                    return null;
                }

                $workspace->freemius_user_id = $userId ?? $workspace->freemius_user_id;
            }

            return [$workspace, $this->project($workspace, $plan, $facts)];
        });

        if ($result === null) {
            return null;
        }

        [$workspace, $change] = $result;
        $this->after($workspace, $change, $via);

        if ($workspace->freemius_user_id !== null) {
            // The list of payments is a view of Freemius' own; failing to copy it must not
            // undo the plan, so it is reported and tried again with the next sync.
            rescue(fn () => $this->payments($workspace, (int) $workspace->freemius_user_id, $subscription), report: true);
        }

        return $workspace;
    }

    /**
     * A license Freemius deleted (`license.deleted`): it cannot be asked for any more, so it
     * counts as cancelled for the practice that pays with it.
     */
    public function deleted(int $licenseId): ?Workspace
    {
        $result = DB::transaction(function () use ($licenseId) {
            $workspace = Workspace::query()->where('freemius_license_id', $licenseId)->lockForUpdate()->first();

            if ($workspace === null || $workspace->plan === null) {
                return null;
            }

            return [$workspace, $this->project($workspace, $workspace->plan, [
                'expiration' => null, 'cancelled' => true, 'renewing' => false, 'cycle' => null,
            ])];
        });

        if ($result === null) {
            return null;
        }

        [$workspace, $change] = $result;
        $this->after($workspace, $change, 'webhook');

        return $workspace;
    }

    /**
     * One license for one practice, and one running license per practice (docs/spec/07).
     */
    private function guardLink(FreemiusPurchase $purchase, Workspace $workspace, int $licenseId): void
    {
        $elsewhere = ($purchase->workspace_id !== null && $purchase->workspace_id !== $workspace->getKey())
            || Workspace::query()->where('freemius_license_id', $licenseId)->whereKeyNot($workspace->getKey())->exists();

        if ($elsewhere) {
            throw BillingRefusal::because(BillingRefusal::LINKED_ELSEWHERE);
        }

        if ($workspace->freemius_license_id !== null && $workspace->freemius_license_id !== $licenseId && self::runsOnLicense($workspace)) {
            throw BillingRefusal::because(BillingRefusal::SUBSCRIPTION_ACTIVE);
        }
    }

    /** The practice pays with a license that still runs: active, unpaid within its grace, or cancelled to a day ahead. */
    public static function runsOnLicense(Workspace $workspace): bool
    {
        return $workspace->freemius_license_id !== null && in_array($workspace->subscription()->status(), [
            SubscriptionStatus::Active, SubscriptionStatus::PastDue, SubscriptionStatus::Cancelled,
        ], true);
    }

    /**
     * Writes the new state on the locked practice and says what changed.
     *
     * @param  array{expiration: ?CarbonImmutable, cancelled: bool, renewing: bool, cycle: ?string}  $facts
     * @return array{from: SubscriptionStatus, to: SubscriptionStatus, changed: bool, payment_failed: bool, read_only: bool, plan_started: bool}
     */
    private function project(Workspace $workspace, Plan $plan, array $facts): array
    {
        $now = CarbonImmutable::now();
        $subscription = $workspace->subscription();
        $from = $subscription->status();
        $before = [$from, $workspace->plan, $workspace->billing_cycle, $workspace->getOriginal('freemius_license_id')];
        $expiration = $facts['expiration'];
        $graceRunning = $workspace->subscription_status === SubscriptionStatus::PastDue
            && $workspace->grace_ends_at !== null && $workspace->grace_ends_at->isAfter($now);

        $state = ['grace_ends_at' => $workspace->grace_ends_at, 'current_period_ends_at' => $expiration];

        if (! $facts['cancelled'] && ($expiration === null || $expiration->isAfter($now))) {
            $state['subscription_status'] = $expiration !== null && ! $facts['renewing'] ? SubscriptionStatus::Cancelled : SubscriptionStatus::Active;
            $state['grace_ends_at'] = null;
        } elseif ($facts['cancelled'] && $graceRunning) {
            // Freemius gave up on the card, but the grace the owner was promised still runs.
            $state['subscription_status'] = SubscriptionStatus::PastDue;
            $state['current_period_ends_at'] = $workspace->current_period_ends_at;
        } elseif ($facts['cancelled']) {
            $state['subscription_status'] = SubscriptionStatus::Expired;
            $state['current_period_ends_at'] = $workspace->current_period_ends_at;
            $state['expired_at'] = $subscription->readOnlySince() ?? $now;
        } elseif ($facts['renewing']) {
            $grace = $workspace->grace_ends_at ?? $now->addDays((int) config('astrolabe.subscription.grace_days'));
            $state['grace_ends_at'] = $grace;
            $state['subscription_status'] = $grace->isAfter($now) ? SubscriptionStatus::PastDue : SubscriptionStatus::Expired;

            if ($state['subscription_status'] === SubscriptionStatus::Expired) {
                $state['expired_at'] = $subscription->readOnlySince() ?? $grace;
            }
        } else {
            $state['subscription_status'] = SubscriptionStatus::Expired;
            $state['expired_at'] = $subscription->readOnlySince() ?? $expiration;
        }

        $to = $state['subscription_status'];

        // A license that is over must not cut a running trial short.
        if ($to === SubscriptionStatus::Expired && $from === SubscriptionStatus::Trialing) {
            $workspace->forceFill(['subscription_synced_at' => $now])->save();

            return ['from' => $from, 'to' => $from, 'changed' => $workspace->wasChanged('freemius_license_id'), 'payment_failed' => false, 'read_only' => false, 'plan_started' => false];
        }

        $notices = $workspace->subscription_notices ?? [];
        $planStarted = $to !== SubscriptionStatus::Expired && in_array($from, [SubscriptionStatus::Trialing, SubscriptionStatus::Expired], true);

        if (in_array($to, [SubscriptionStatus::Active, SubscriptionStatus::Cancelled], true) || $planStarted) {
            // A new plan, or a payment that came through: the next trouble is told again.
            $notices = [];
        }

        $paymentFailed = $to === SubscriptionStatus::PastDue && ! isset($notices['payment_failed']);
        // Told once per read-only spell, here or by the sweep (the same mark).
        $readOnly = $to === SubscriptionStatus::Expired && ! isset($notices['read_only']);

        if ($paymentFailed) {
            $notices['payment_failed'] = $now->toIso8601ZuluString();
        }

        if ($readOnly) {
            $notices['read_only'] = $now->toIso8601ZuluString();
        }

        $workspace->forceFill([
            ...$state,
            'plan' => $plan,
            'billing_cycle' => $to === SubscriptionStatus::Expired ? $workspace->billing_cycle : $facts['cycle'],
            'expired_at' => $to === SubscriptionStatus::Expired ? $state['expired_at'] : null,
            'subscription_notices' => $notices === [] ? null : $notices,
            'subscription_synced_at' => $now,
        ])->save();

        $after = [$workspace->subscription()->status(), $workspace->plan, $workspace->billing_cycle, $workspace->freemius_license_id];

        return [
            'from' => $from,
            'to' => $after[0],
            'changed' => $before !== $after,
            'payment_failed' => $paymentFailed,
            'read_only' => $readOnly,
            'plan_started' => $planStarted,
        ];
    }

    /**
     * After the commit: the audit entry, the owner's email, and a deletion the sweep
     * scheduled taken back when the practice is paid for again.
     *
     * @param  array{from: SubscriptionStatus, to: SubscriptionStatus, changed: bool, payment_failed: bool, read_only: bool, plan_started: bool}  $change
     */
    private function after(Workspace $workspace, array $change, string $via): void
    {
        $this->current->run($workspace, function () use ($workspace, $change, $via) {
            if ($change['changed']) {
                Audit::record(AuditEvent::SubscriptionChanged, $workspace, [
                    'from' => $change['from']->value,
                    'to' => $change['to']->value,
                    'plan' => $workspace->plan?->value,
                    'billing_cycle' => $workspace->billing_cycle,
                    'via' => $via,
                ]);
            }

            if ($workspace->isPendingDeletion() && $workspace->deletion_requested_by === null && ! $workspace->subscription()->isReadOnly()) {
                $this->cancelDeletion->handle($workspace, cause: 'plan');
            }
        });

        if ($change['payment_failed']) {
            $this->tellOwners($workspace, new PaymentFailed(
                $workspace->name,
                $workspace->grace_ends_at->toIso8601ZuluString(),
                (int) $workspace->getKey(),
            ));
        }

        if ($change['read_only']) {
            $this->tellOwners($workspace, new PracticeNowReadOnly(
                $workspace->name,
                PracticeNowReadOnly::PLAN,
                $workspace->subscription()->deletionScheduledOn()->toIso8601ZuluString(),
                (int) $workspace->getKey(),
            ));
        }
    }

    /**
     * Copies the practice's payments and refunds from Freemius (those of the licenses it
     * claimed), newest Freemius knows first. Amounts are kept positive with their type.
     *
     * @param  array<string, mixed>|null  $subscription  the current license's, for the billing cycle
     */
    private function payments(Workspace $workspace, int $userId, ?array $subscription): void
    {
        $licenses = FreemiusPurchase::query()->where('workspace_id', $workspace->getKey())->pluck('license_id')->map(fn ($id) => (int) $id)->all();
        $cycle = $subscription !== null ? Freemius::cycle($subscription['billing_cycle'] ?? null) : null;
        $now = now();

        $payments = collect($this->api->payments($userId))
            ->filter(fn (array $payment) => in_array($payment['type'] ?? null, [SubscriptionPayment::PAYMENT, SubscriptionPayment::REFUND], true)
                && isset($payment['id']) && self::date($payment['created'] ?? null) !== null
                && Freemius::acceptsEnvironment($payment['environment'] ?? 0)
                && in_array((int) ($payment['license_id'] ?? 0), $licenses, true));

        if ($payments->isEmpty()) {
            return;
        }

        // A payment of an earlier subscription keeps the cycle it was stored with.
        $known = DB::table('subscription_payments')
            ->whereIn('freemius_payment_id', $payments->pluck('id')->map(fn ($id) => (int) $id))
            ->pluck('billing_cycle', 'freemius_payment_id');

        $rows = $payments->map(fn (array $payment) => [
            'workspace_id' => $workspace->getKey(),
            'freemius_payment_id' => (int) $payment['id'],
            'type' => $payment['type'],
            'gross' => self::decimal($payment['gross'] ?? 0),
            'vat' => self::decimal($payment['vat'] ?? 0),
            'currency' => strtoupper(substr((string) ($payment['currency'] ?? config('astrolabe.subscription.currency')), 0, 3)),
            'plan' => Freemius::planFor($payment['plan_id'] ?? null)?->value,
            'billing_cycle' => $subscription !== null && (int) ($payment['subscription_id'] ?? 0) === (int) $subscription['id']
                ? $cycle
                : ($known[(int) $payment['id']] ?? null),
            'is_renewal' => (bool) ($payment['is_renewal'] ?? false),
            'paid_at' => self::date($payment['created']),
            'created_at' => $now,
            'updated_at' => $now,
        ])->values()->all();

        DB::table('subscription_payments')->upsert(
            $rows,
            ['freemius_payment_id'],
            ['type', 'gross', 'vat', 'currency', 'plan', 'billing_cycle', 'is_renewal', 'paid_at', 'updated_at'],
        );
    }

    /** The purchase row for the license, made if new, with what Freemius says about it now. */
    private function remember(int $licenseId, ?int $userId, Plan $plan, int $environment, ?string $email): FreemiusPurchase
    {
        DB::table('freemius_purchases')->insertOrIgnore([
            'license_id' => $licenseId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $purchase = FreemiusPurchase::query()->where('license_id', $licenseId)->firstOrFail();
        $purchase->forceFill(array_filter([
            'freemius_user_id' => $userId,
            'plan' => $plan,
            'environment' => $environment,
            'email' => self::email($email),
        ], fn ($value) => $value !== null))->save();

        return $purchase;
    }

    /** The owner hears about the plan by email whatever their settings; only a confirmed address. */
    private function tellOwners(Workspace $workspace, Notification $notification): void
    {
        $workspace->users()
            ->wherePivot('role', WorkspaceRole::Owner->value)
            ->wherePivot('status', MembershipStatus::Active->value)
            ->whereNotNull('users.email_verified_at')
            ->get()
            ->each->notify($notification);
    }

    /** Freemius' moments are UTC, "2026-12-02 10:00:00". */
    public static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (Throwable) {
            return null;
        }
    }

    public static function email(mixed $email): ?string
    {
        return is_string($email) && trim($email) !== '' ? mb_strtolower(trim($email)) : null;
    }

    /** A positive amount with two decimals, as the DECIMAL column keeps it. */
    private static function decimal(mixed $amount): string
    {
        return number_format(abs((float) $amount), 2, '.', '');
    }
}
