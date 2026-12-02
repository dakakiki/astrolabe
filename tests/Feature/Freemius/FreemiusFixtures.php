<?php

namespace Tests\Feature\Freemius;

use App\Models\FreemiusPurchase;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * A made-up Freemius for the B2 tests: keys, product and plans of its own (never the local
 * .env's), and an API that answers from the arrays below, so a test changes a license
 * between two requests the way Freemius would. Any other request fails the test
 * (Http::preventStrayRequests()).
 */
trait FreemiusFixtures
{
    protected const PRODUCT = 4242;

    protected const SECRET = 'sk_made_up_secret';

    protected const PUBLIC = 'pk_made_up_public';

    protected const SOLO = 501;

    protected const PROFESSIONAL = 502;

    protected const API = 'https://api.freemius.test/v1/products/4242/';

    /** @var array<int, array<string, mixed>> */
    protected array $fsLicenses = [];

    /** @var array<int, array<string, mixed>> by license id */
    protected array $fsSubscriptions = [];

    /** @var array<int, array<string, mixed>> */
    protected array $fsUsers = [];

    /** @var array<int, list<array<string, mixed>>|string> by user id; a string = the list fails */
    protected array $fsPayments = [];

    /** @var array<int, string> by payment id */
    protected array $fsInvoices = [];

    /** Freemius answers every request with a server error. */
    protected bool $fsDown = false;

    protected function setUpFreemius(bool $sandbox = false): void
    {
        config([
            'astrolabe.freemius.product_id' => self::PRODUCT,
            'astrolabe.freemius.store_id' => 777,
            'astrolabe.freemius.api_token' => 'made-up-bearer-token',
            'astrolabe.freemius.secret_key' => self::SECRET,
            'astrolabe.freemius.public_key' => self::PUBLIC,
            'astrolabe.freemius.sandbox' => $sandbox,
            'astrolabe.freemius.api_base' => 'https://api.freemius.test/v1',
            'astrolabe.freemius.plans' => ['solo' => self::SOLO, 'professional' => self::PROFESSIONAL],
        ]);

        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->answer($request));
    }

    private function answer(Request $request): mixed
    {
        $url = $request->url();

        if (! str_starts_with($url, self::API) || $request->header('Authorization') !== ['Bearer made-up-bearer-token']) {
            return null;
        }

        if ($this->fsDown) {
            return Http::response(['error' => ['message' => 'Internal detail of Freemius']], 500);
        }

        $path = parse_url(substr($url, strlen(self::API) - 1), PHP_URL_PATH);
        $missing = Http::response(['error' => ['message' => 'Not found.']], 404);

        return match (true) {
            (bool) preg_match('#^/licenses/(\d+)\.json$#', $path, $m) => isset($this->fsLicenses[(int) $m[1]]) ? Http::response($this->fsLicenses[(int) $m[1]]) : $missing,
            (bool) preg_match('#^/licenses/(\d+)/subscription\.json$#', $path, $m) => isset($this->fsSubscriptions[(int) $m[1]]) ? Http::response($this->fsSubscriptions[(int) $m[1]]) : $missing,
            (bool) preg_match('#^/users/(\d+)\.json$#', $path, $m) => isset($this->fsUsers[(int) $m[1]]) ? Http::response($this->fsUsers[(int) $m[1]]) : $missing,
            (bool) preg_match('#^/users/(\d+)/payments\.json$#', $path, $m) => is_string($this->fsPayments[(int) $m[1]] ?? null)
                ? Http::response('Service unavailable', 503)
                : Http::response(['payments' => $this->fsPayments[(int) $m[1]] ?? []]),
            (bool) preg_match('#^/payments/(\d+)/invoice\.pdf$#', $path, $m) => isset($this->fsInvoices[(int) $m[1]]) ? Http::response($this->fsInvoices[(int) $m[1]], 200, ['Content-Type' => 'application/pdf']) : $missing,
            $path === '/portal/login.json' && $request->method() === 'POST' => Http::response([
                'token' => 'one-time',
                'link' => 'https://customers.freemius.test/login?token=one-time',
            ]),
            default => null,
        };
    }

    /** A Freemius moment, as the API writes it. */
    protected static function fsDate(CarbonImmutable $moment): string
    {
        return $moment->utc()->format('Y-m-d H:i:s');
    }

    /**
     * A license (renewing monthly unless told otherwise) of a buyer with this address.
     *
     * @param  array<string, mixed>  $over
     * @param  array<string, mixed>|false|null  $subscription  false = none; null = a monthly one renewing at the expiration
     * @return array<string, mixed>
     */
    protected function fsLicense(int $id, string $email = 'buyer@example.com', array $over = [], array|false|null $subscription = null): array
    {
        $userId = $over['user_id'] ?? 9000 + $id;
        $expiration = CarbonImmutable::now()->addMonth();

        $license = $this->fsLicenses[$id] = [
            'id' => $id,
            'plan_id' => self::PROFESSIONAL,
            'pricing_id' => 125991,
            'user_id' => $userId,
            'quota' => 1,
            'expiration' => self::fsDate($expiration),
            'is_cancelled' => false,
            'environment' => 0,
            'created' => self::fsDate(CarbonImmutable::now()),
            'updated' => self::fsDate(CarbonImmutable::now()),
            ...$over,
        ];

        $this->fsUsers[$userId] ??= ['id' => $userId, 'email' => $email, 'first' => 'Vera', 'last' => 'Vega'];

        if ($subscription === false) {
            unset($this->fsSubscriptions[$id]);
        } else {
            $this->fsSubscriptions[$id] = [
                'id' => 7000 + $id,
                'license_id' => $id,
                'plan_id' => $license['plan_id'],
                'billing_cycle' => 1,
                'next_payment' => $license['expiration'],
                'canceled_at' => null,
                'currency' => 'eur',
                'amount_per_cycle' => 29,
                'failed_payments' => 0,
                'environment' => $license['environment'],
                ...($subscription ?? []),
            ];
        }

        return $license;
    }

    /**
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    protected function fsPayment(int $id, int $licenseId, array $over = []): array
    {
        $license = $this->fsLicenses[$licenseId];

        return $this->fsPayments[$license['user_id']][] = [
            'id' => $id,
            'user_id' => $license['user_id'],
            'license_id' => $licenseId,
            'plan_id' => $license['plan_id'],
            'subscription_id' => 7000 + $licenseId,
            'gross' => 29,
            'vat' => 5.8,
            'currency' => 'eur',
            'type' => 'payment',
            'bound_payment_id' => null,
            'is_renewal' => false,
            'environment' => $license['environment'],
            'created' => self::fsDate(CarbonImmutable::now()),
            ...$over,
        ];
    }

    /** Links the license to the practice as if it had been bought from it. */
    protected function linked(Workspace $workspace, int $licenseId): Workspace
    {
        $license = $this->fsLicenses[$licenseId];

        FreemiusPurchase::query()->create([
            'license_id' => $licenseId,
            'freemius_user_id' => $license['user_id'],
            'workspace_id' => $workspace->getKey(),
            'claimed_at' => now(),
            'plan' => 'professional',
        ]);

        $workspace->forceFill(['freemius_license_id' => $licenseId, 'freemius_user_id' => $license['user_id']])->save();

        return $workspace;
    }

    /**
     * Posts a webhook event as Freemius does: JSON, signed over the raw body.
     *
     * @param  array<string, mixed>  $event
     */
    protected function webhook(array $event, ?string $secret = self::SECRET): TestResponse
    {
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

        if ($secret !== null) {
            $server['HTTP_X_SIGNATURE'] = hash_hmac('sha256', $body, $secret);
        }

        return $this->call('POST', '/api/v1/freemius/webhook', [], [], [], $server, $body);
    }

    /**
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    protected function event(string $type, int $licenseId, array $over = []): array
    {
        return [
            'id' => (string) random_int(100000, 999999999),
            'type' => $type,
            'plugin_id' => self::PRODUCT,
            'user_id' => $this->fsLicenses[$licenseId]['user_id'] ?? null,
            'data' => [],
            'objects' => ['license' => ['id' => $licenseId]],
            ...$over,
        ];
    }

    /** The page Freemius sends a website buyer to, with its signature appended last. */
    protected function redirectUrl(int $licenseId, string $email = 'buyer@example.com', ?string $secret = self::SECRET): string
    {
        $url = 'https://app.astrolabe.test/billing/claim?'.http_build_query([
            'user_id' => $this->fsLicenses[$licenseId]['user_id'] ?? 1,
            'plan_id' => self::PROFESSIONAL,
            'email' => $email,
            'currency' => 'eur',
            'amount' => '29.00',
            'tax' => '5.80',
            'license_id' => $licenseId,
            'subscription_id' => 7000 + $licenseId,
            'billing_cycle' => 1,
            'expiration' => '2027-01-02 10:00:00',
            'action' => 'purchase',
        ]);

        return $url.'&signature='.hash_hmac('sha256', $url, (string) $secret);
    }

    protected function practiceOf(User $owner): Workspace
    {
        return Workspace::query()->findOrFail($owner->current_workspace_id);
    }
}
