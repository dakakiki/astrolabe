<?php

namespace Tests\Feature\Freemius;

use App\Enums\Plan;
use App\Enums\SubscriptionStatus;
use App\Models\FreemiusPurchase;
use App\Models\User;
use App\Notifications\PaymentFailed;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * `POST /api/v1/freemius/webhook` (docs/spec/07, B2): signed by Freemius or refused, taken
 * once per event, and only a pointer to the license, which is asked for again.
 */
class WebhookTest extends TestCase
{
    use FreemiusFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'UTC'));
        $this->setUpFreemius();
        Notification::fake();
    }

    public function test_a_website_purchase_goes_to_the_practice_of_the_buyers_confirmed_address(): void
    {
        $owner = User::factory()->onTrial()->create(['email' => 'vera@example.com']);
        $this->fsLicense(55, 'Vera@Example.com');

        $this->webhook($this->event('license.created', 55, ['id' => '8001']))
            ->assertOk()
            ->assertJsonPath('data.received', true);

        $practice = $this->practiceOf($owner);
        $this->assertSame(55, $practice->freemius_license_id);
        $this->assertSame(SubscriptionStatus::Active, $practice->subscription_status);
        $this->assertSame(Plan::Professional, $practice->plan);

        $purchase = FreemiusPurchase::query()->sole();
        $this->assertSame($practice->getKey(), $purchase->workspace_id);
        $this->assertNotNull($purchase->claimed_at);

        $event = DB::table('freemius_events')->sole();
        $this->assertSame('8001', $event->event_id);
        $this->assertSame('license.created', $event->type);
        $this->assertSame(55, (int) $event->license_id);
        $this->assertNotNull($event->processed_at);
        // Ids and the type only: no payload is kept.
        $this->assertEqualsCanonicalizing(['id', 'event_id', 'type', 'license_id', 'received_at', 'processed_at'], array_keys((array) $event));
    }

    public function test_a_wrong_or_missing_signature_is_refused_and_nothing_happens(): void
    {
        User::factory()->onTrial()->create(['email' => 'buyer@example.com']);
        $this->fsLicense(55);

        $this->webhook($this->event('license.created', 55), 'sk_someone_else')->assertUnauthorized();
        $this->webhook($this->event('license.created', 55), null)->assertUnauthorized();

        // A tampered body with the original signature.
        $body = json_encode($this->event('license.created', 55));
        $this->call('POST', '/api/v1/freemius/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, self::SECRET),
        ], str_replace('55', '56', $body))->assertUnauthorized();

        // Without the keys nothing can be verified.
        config(['astrolabe.freemius.secret_key' => null]);
        $this->webhook($this->event('license.created', 55), '')->assertUnauthorized();

        $this->assertSame(0, DB::table('freemius_events')->count());
        $this->assertSame(0, FreemiusPurchase::query()->count());
        Http::assertNothingSent();
    }

    public function test_another_products_event_is_ignored(): void
    {
        $this->fsLicense(55);

        $this->webhook($this->event('license.created', 55, ['plugin_id' => 1234]))
            ->assertOk()
            ->assertJsonPath('data.received', false);

        $this->assertSame(0, DB::table('freemius_events')->count());
        Http::assertNothingSent();
    }

    public function test_an_event_seen_before_is_answered_and_not_done_twice(): void
    {
        $owner = User::factory()->withWorkspace()->create();
        $this->fsLicense(55);
        $this->linked($this->practiceOf($owner), 55);
        $event = $this->event('license.updated', 55, ['id' => '9001']);

        $this->webhook($event)->assertOk();
        $asked = count(Http::recorded());
        $this->webhook($event)->assertOk()->assertJsonPath('data.received', true);

        $this->assertSame(1, DB::table('freemius_events')->count());
        $this->assertSame($asked, count(Http::recorded()), 'the second delivery asks Freemius nothing');
    }

    public function test_a_purchase_for_an_unconfirmed_address_waits_unclaimed(): void
    {
        $owner = User::factory()->unverified()->onTrial()->create(['email' => 'buyer@example.com']);
        $this->fsLicense(55);

        $this->webhook($this->event('license.created', 55))->assertOk();

        $this->assertNull($this->practiceOf($owner)->freemius_license_id);
        $purchase = FreemiusPurchase::query()->sole();
        $this->assertNull($purchase->workspace_id);
        $this->assertSame('buyer@example.com', $purchase->email);
        $this->assertSame(Plan::Professional, $purchase->plan);
    }

    public function test_a_practice_that_already_pays_does_not_take_a_second_license(): void
    {
        $owner = User::factory()->onTrial()->create(['email' => 'buyer@example.com']);
        $this->fsLicense(54);
        $this->linked($this->practiceOf($owner), 54);
        $this->webhook($this->event('license.updated', 54))->assertOk();

        $this->fsLicense(55);
        $this->webhook($this->event('license.created', 55))->assertOk();

        $this->assertSame(54, $this->practiceOf($owner)->freemius_license_id);
        $this->assertNull(FreemiusPurchase::query()->where('license_id', 55)->sole()->workspace_id);
    }

    public function test_a_renewal_that_failed_makes_the_practice_past_due_from_the_subscription_event(): void
    {
        $owner = User::factory()->withWorkspace()->create();
        $this->fsLicense(55, over: ['expiration' => self::fsDate(CarbonImmutable::now()->subHour())]);
        $this->linked($this->practiceOf($owner), 55);

        $this->webhook($this->event('subscription.renewal.failed', 55, [
            'objects' => ['subscription' => ['id' => 7055, 'license_id' => 55]],
        ]))->assertOk();

        $practice = $this->practiceOf($owner);
        $this->assertSame(SubscriptionStatus::PastDue, $practice->subscription_status);
        $this->assertEquals(CarbonImmutable::now()->addDays(14), $practice->grace_ends_at);
        Notification::assertSentToTimes($owner, PaymentFailed::class, 1);
    }

    public function test_a_payment_event_copies_the_payment(): void
    {
        $owner = User::factory()->withWorkspace()->create();
        $this->fsLicense(55);
        $this->linked($this->practiceOf($owner), 55);
        $this->fsPayment(3001, 55);

        $this->webhook($this->event('payment.created', 55, [
            'objects' => ['payment' => ['id' => 3001, 'license_id' => 55]],
        ]))->assertOk();

        $this->assertSame([3001], DB::table('subscription_payments')->pluck('freemius_payment_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_a_deleted_license_ends_the_plan(): void
    {
        $owner = User::factory()->withWorkspace()->create();
        $this->fsLicense(55);
        $this->linked($this->practiceOf($owner), 55);
        unset($this->fsLicenses[55]);

        $this->webhook($this->event('license.deleted', 55))->assertOk();

        $this->assertTrue($this->practiceOf($owner)->subscription()->isReadOnly());
    }

    public function test_a_changed_address_moves_the_purchase_that_waits_for_it(): void
    {
        $this->fsLicense(55, 'old@example.com');
        $this->webhook($this->event('license.created', 55))->assertOk();
        $this->assertSame('old@example.com', FreemiusPurchase::query()->sole()->email);

        $this->fsUsers[9055]['email'] = 'New@Example.com';
        $this->webhook($this->event('user.email.changed', 55, ['objects' => ['user' => ['id' => 9055]]]))->assertOk();

        $this->assertSame('new@example.com', FreemiusPurchase::query()->sole()->email);
    }
}
