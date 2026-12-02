<?php

namespace Tests\Feature\Freemius;

use App\Actions\Workspaces\DeletePractice;
use App\Enums\ClientStatus;
use App\Enums\PortalAccessStatus;
use App\Models\Client;
use App\Models\FreemiusPurchase;
use App\Models\PortalAccess;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Freemius\FreemiusSync;
use App\Support\Retention\Retention;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\AddsWorkspaceMembers;
use Tests\TestCase;

/**
 * Settings → Plan & billing on the server (docs/spec/07, B2): the checkout's options, the
 * Customer Portal link, invoices fetched for the owner, "Refresh", the payment list — and
 * where Freemius' rows go when a practice or an unclaimed purchase does.
 */
class BillingEndpointsTest extends TestCase
{
    use AddsWorkspaceMembers, FreemiusFixtures, RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    private User $owner;

    private Workspace $practice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'UTC'));
        $this->setUpFreemius();
        Notification::fake();

        $this->owner = User::factory()->onTrial()->create(['name' => 'Vera Maria Vega', 'email' => 'vera@example.com']);
        $this->practice = $this->practiceOf($this->owner);
    }

    /** The practice pays with license 55, synced, with two payments and a refund. */
    private function paying(): void
    {
        $this->fsLicense(55, 'vera@example.com');
        $this->linked($this->practice, 55);
        $this->fsPayment(1001, 55, ['created' => '2026-10-02 10:00:00']);
        $this->fsPayment(1002, 55, ['created' => '2026-11-02 10:00:00', 'is_renewal' => true]);
        $this->fsPayment(1003, 55, ['type' => 'refund', 'gross' => -10, 'vat' => -2, 'created' => '2026-11-05 10:00:00']);
        app(FreemiusSync::class)->license(55);
    }

    public function test_the_checkout_gets_the_plan_and_the_owner_as_a_fixed_buyer(): void
    {
        $this->actingAs($this->owner)->getJson('/api/v1/subscription/checkout?plan=solo&cycle=annual')
            ->assertOk()
            ->assertExactJson(['data' => [
                'product_id' => self::PRODUCT,
                'public_key' => self::PUBLIC,
                'plan_id' => self::SOLO,
                'billing_cycle' => 'annual',
                'currency' => 'eur',
                'user_email' => 'vera@example.com',
                'user_firstname' => 'Vera',
                'user_lastname' => 'Maria Vega',
                'readonly_user' => true,
                'sandbox' => null,
            ]]);

        Http::assertNothingSent();
    }

    public function test_the_sandbox_token_comes_only_in_sandbox_mode(): void
    {
        config(['astrolabe.freemius.sandbox' => true]);
        $ctx = (string) now()->getTimestamp();

        $this->actingAs($this->owner)->getJson('/api/v1/subscription/checkout?plan=professional&cycle=monthly')
            ->assertOk()
            ->assertJsonPath('data.plan_id', self::PROFESSIONAL)
            ->assertJsonPath('data.sandbox', [
                'token' => md5($ctx.self::PRODUCT.self::SECRET.self::PUBLIC.'checkout'),
                'ctx' => $ctx,
            ]);

        $this->actingAs($this->owner)->getJson('/api/v1/subscription')->assertJsonPath('data.freemius.sandbox', true);
    }

    public function test_the_checkout_is_refused_when_the_practice_already_pays_or_when_asked_wrong(): void
    {
        $this->actingAs($this->owner)->getJson('/api/v1/subscription/checkout?plan=studio&cycle=weekly')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['plan', 'cycle']);
        $this->actingAs($this->memberOf($this->owner))->getJson('/api/v1/subscription/checkout?plan=solo&cycle=monthly')
            ->assertForbidden();

        $this->paying();
        $this->actingAs($this->owner)->getJson('/api/v1/subscription/checkout?plan=solo&cycle=monthly')
            ->assertConflict()
            ->assertJsonPath('code', 'subscription_active');

        // A cancelled plan still running is changed in the portal too; one that ended is bought again.
        $this->fsSubscriptions[55]['canceled_at'] = self::fsDate(now()->toImmutable());
        $this->fsSubscriptions[55]['next_payment'] = null;
        app(FreemiusSync::class)->license(55);
        $this->actingAs($this->owner)->getJson('/api/v1/subscription/checkout?plan=solo&cycle=monthly')->assertConflict();

        $this->travel(40)->days();
        $this->actingAs($this->owner)->getJson('/api/v1/subscription/checkout?plan=solo&cycle=monthly')->assertOk();
    }

    public function test_without_the_keys_nothing_is_sold(): void
    {
        config(['astrolabe.freemius.api_token' => '']);

        $this->actingAs($this->owner)->getJson('/api/v1/subscription/checkout?plan=solo&cycle=monthly')
            ->assertStatus(503)
            ->assertJsonPath('code', 'freemius_not_configured');
        $this->actingAs($this->owner)->postJson('/api/v1/subscription/purchases', ['license_id' => 55])
            ->assertStatus(503);
    }

    public function test_freemius_failing_is_a_502_without_its_answer(): void
    {
        $this->paying();
        $this->fsDown = true;

        $this->actingAs($this->owner)->postJson('/api/v1/subscription/purchases', ['license_id' => 55])
            ->assertStatus(502)
            ->assertJsonPath('code', 'freemius_unavailable')
            ->assertDontSee('Internal detail');
        $this->actingAs($this->owner)->postJson('/api/v1/subscription/sync')->assertStatus(502);
        $this->actingAs($this->owner)->postJson('/api/v1/subscription/portal', ['section' => 'profile'])->assertStatus(502);

        // What the practice had stays as it was.
        $this->assertSame(55, $this->practice->refresh()->freemius_license_id);
        $this->assertFalse($this->practice->subscription()->isReadOnly());
    }

    public function test_the_customer_portal_opens_at_the_section_asked_for(): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/subscription/portal', ['section' => 'subscriptions'])
            ->assertConflict()
            ->assertJsonPath('code', 'no_freemius_user');

        $this->paying();

        $this->actingAs($this->owner)->postJson('/api/v1/subscription/portal', ['section' => 'subscriptions'])
            ->assertOk()
            ->assertJsonPath('data.url', 'https://customers.freemius.test/login?token=one-time&next='.urlencode('/store/777/subscriptions'));

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/portal/login.json')
            && $request->data() === ['id' => 9055]);

        $this->actingAs($this->owner)->postJson('/api/v1/subscription/portal', ['section' => 'cards'])
            ->assertUnprocessable();
        $this->actingAs($this->memberOf($this->owner))->postJson('/api/v1/subscription/portal', ['section' => 'profile'])
            ->assertForbidden();
    }

    public function test_refresh_asks_freemius_again_and_needs_a_license(): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/subscription/sync')
            ->assertConflict()
            ->assertJsonPath('code', 'no_license');

        $this->paying();
        $this->fsLicenses[55]['plan_id'] = self::SOLO;

        $this->actingAs($this->owner)->postJson('/api/v1/subscription/sync')
            ->assertOk()
            ->assertJsonPath('data.subscription.plan', 'solo');
    }

    public function test_the_owner_sees_the_payments_newest_first_and_a_member_only_the_plan(): void
    {
        $this->paying();
        $client = Client::factory()->inWorkspace($this->practice->id)->create();
        PortalAccess::query()->forceCreate(['workspace_id' => $this->practice->id, 'client_id' => $client->id, 'email' => 'ana@example.com', 'status' => PortalAccessStatus::Active, 'invited_at' => now()]);
        $archived = Client::factory()->inWorkspace($this->practice->id)->create(['status' => ClientStatus::Archived]);
        PortalAccess::query()->forceCreate(['workspace_id' => $this->practice->id, 'client_id' => $archived->id, 'email' => 'old@example.com', 'status' => PortalAccessStatus::Active, 'invited_at' => now()]);

        $payments = $this->actingAs($this->owner)->getJson('/api/v1/subscription')
            ->assertOk()
            ->assertJsonPath('data.billing_cycle', 'monthly')
            ->assertJsonPath('data.freemius', ['linked' => true, 'sandbox' => false])
            // Only clients who can use the portal now: what a move to Solo would pause.
            ->assertJsonPath('data.usage.portal_clients', 1)
            ->json('data.payments');

        $this->assertCount(3, $payments);
        $this->assertSame(['refund', 'payment', 'payment'], array_column($payments, 'type'));
        $this->assertSame([12, 34.8, 34.8], array_column($payments, 'amount'));
        $this->assertSame(['2026-11-05T10:00:00Z', '2026-11-02T10:00:00Z', '2026-10-02T10:00:00Z'], array_column($payments, 'paid_at'));
        $this->assertSame([false, true, true], array_column($payments, 'has_invoice'));
        $this->assertSame(['EUR', 'professional', 'monthly'], [$payments[1]['currency'], $payments[1]['plan'], $payments[1]['billing_cycle']]);

        $this->actingAs($this->memberOf($this->owner))->getJson('/api/v1/subscription')
            ->assertOk()
            ->assertJsonPath('data.subscription.plan', 'professional')
            ->assertJsonPath('data.payments', []);
    }

    public function test_an_invoice_comes_through_the_server_for_the_owner_of_that_practice_only(): void
    {
        $this->paying();
        $this->fsInvoices[1002] = self::PDF;
        $payment = DB::table('subscription_payments')->where('freemius_payment_id', 1002)->value('id');
        $refund = DB::table('subscription_payments')->where('freemius_payment_id', 1003)->value('id');

        $response = $this->actingAs($this->owner)->get("/api/v1/subscription/payments/{$payment}/invoice")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="astrolabe-invoice-2026-11-02-1002.pdf"');
        $this->assertSame(self::PDF, $response->getContent());
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/payments/1002/invoice.pdf')
            && $request->header('Authorization') === ['Bearer made-up-bearer-token']);

        // A refund has no invoice; another practice's payment does not exist here; members get none.
        $this->actingAs($this->owner)->getJson("/api/v1/subscription/payments/{$refund}/invoice")->assertNotFound();
        $stranger = User::factory()->withWorkspace()->create();
        $this->actingAs($stranger)->getJson("/api/v1/subscription/payments/{$payment}/invoice")->assertNotFound();
        $this->actingAs($this->memberOf($this->owner))->getJson("/api/v1/subscription/payments/{$payment}/invoice")->assertForbidden();

        // Something that is not a PDF is not passed on.
        $this->fsInvoices[1002] = '<html>Sign in</html>';
        $this->actingAs($this->owner)->getJson("/api/v1/subscription/payments/{$payment}/invoice")
            ->assertStatus(502)
            ->assertJsonPath('code', 'freemius_unavailable');
    }

    public function test_an_unclaimed_purchase_and_old_events_go_after_ninety_days(): void
    {
        $this->paying();
        FreemiusPurchase::query()->create(['license_id' => 77, 'email' => 'nobody@example.com']);
        DB::table('freemius_events')->insert([
            ['event_id' => 'old', 'type' => 'license.created', 'received_at' => now()],
        ]);

        $this->travel(91)->days();
        DB::table('freemius_events')->insert([
            ['event_id' => 'new', 'type' => 'license.updated', 'received_at' => now()],
        ]);

        $counts = app(Retention::class)->apply(CarbonImmutable::now());

        $this->assertSame(1, $counts['freemius_purchases']);
        $this->assertSame(1, $counts['freemius_events']);
        $this->assertSame([55], FreemiusPurchase::query()->pluck('license_id')->all());
        $this->assertSame(['new'], DB::table('freemius_events')->pluck('event_id')->all());
    }

    public function test_deleting_the_practice_takes_its_licenses_and_payments_with_it(): void
    {
        $this->paying();

        $counts = app(DeletePractice::class)->handle($this->practice);

        $this->assertSame(3, $counts['subscription_payments']);
        $this->assertSame(1, $counts['freemius_purchases']);
        $this->assertSame(0, DB::table('subscription_payments')->count());
        $this->assertSame(0, FreemiusPurchase::query()->count());
    }
}
