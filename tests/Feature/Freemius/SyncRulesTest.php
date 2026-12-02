<?php

namespace Tests\Feature\Freemius;

use App\Enums\AuditEvent;
use App\Enums\Plan;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\FreemiusPurchase;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\PaymentFailed;
use App\Notifications\PracticeDeletionCancelled;
use App\Notifications\PracticeNowReadOnly;
use App\Support\Freemius\FreemiusSync;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * FreemiusSync (docs/spec/07, B2): how a Freemius license and its subscription become the
 * practice's plan and status, the emails and audit that go with it, and the payments.
 */
class SyncRulesTest extends TestCase
{
    use FreemiusFixtures, RefreshDatabase;

    private User $owner;

    private Workspace $practice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'UTC'));
        $this->setUpFreemius();
        Notification::fake();

        $this->owner = User::factory()->onTrial()->create(['email' => 'vera@example.com']);
        $this->practice = $this->practiceOf($this->owner);
    }

    private function sync(int $licenseId = 55): ?Workspace
    {
        $workspace = app(FreemiusSync::class)->license($licenseId);
        $this->practice->refresh();

        return $workspace;
    }

    private function changes(): int
    {
        return AuditLog::query()->where('event', AuditEvent::SubscriptionChanged)->count();
    }

    public function test_a_renewing_license_is_an_active_plan_until_its_expiration_and_audits_only_changes(): void
    {
        $this->fsLicense(55, 'vera@example.com', ['plan_id' => self::SOLO], ['billing_cycle' => 12]);
        $this->linked($this->practice, 55);

        $this->assertSame($this->practice->getKey(), $this->sync()?->getKey());

        $this->assertSame(SubscriptionStatus::Active, $this->practice->subscription_status);
        $this->assertSame(Plan::Solo, $this->practice->plan);
        $this->assertSame('annual', $this->practice->billing_cycle);
        $this->assertEquals(CarbonImmutable::now()->addMonth(), $this->practice->current_period_ends_at);
        $this->assertNull($this->practice->grace_ends_at);
        $this->assertNull($this->practice->expired_at);
        $this->assertEquals(CarbonImmutable::now(), $this->practice->subscription_synced_at);
        // The trial's end stays as history; the trial is over because the plan is active.
        $this->assertNotNull($this->practice->trial_ends_at);
        $this->assertFalse($this->practice->subscription()->isTrial());

        $entry = AuditLog::query()->where('event', AuditEvent::SubscriptionChanged)->sole();
        $this->assertSame(['from' => 'trialing', 'to' => 'active', 'plan' => 'solo', 'billing_cycle' => 'annual', 'via' => 'sync'], $entry->properties);
        $this->assertSame($this->practice->getKey(), $entry->workspace_id);

        $this->sync();
        $this->assertSame(1, $this->changes(), 'nothing changed, nothing audited');
    }

    public function test_a_cancelled_subscription_runs_to_the_end_of_the_paid_period(): void
    {
        $this->fsLicense(55, subscription: ['canceled_at' => self::fsDate(CarbonImmutable::now()), 'next_payment' => null]);
        $this->linked($this->practice, 55);

        $this->sync();

        $this->assertSame(SubscriptionStatus::Cancelled, $this->practice->subscription_status);
        $this->assertEquals(CarbonImmutable::now()->addMonth(), $this->practice->subscription()->endsAt());
        $this->assertFalse($this->practice->subscription()->isReadOnly());
    }

    public function test_a_license_given_for_good_is_active_without_an_end(): void
    {
        $this->fsLicense(55, over: ['expiration' => null], subscription: false);
        $this->linked($this->practice, 55);

        $this->sync();

        $this->assertSame(SubscriptionStatus::Active, $this->practice->subscription_status);
        $this->assertNull($this->practice->current_period_ends_at);
        $this->assertNull($this->practice->billing_cycle);
    }

    public function test_an_unpaid_renewal_is_past_due_with_a_grace_and_one_email_per_failure(): void
    {
        $this->fsLicense(55);
        $this->linked($this->practice, 55);
        $this->sync();

        // A month later the renewal fails: the license expires while Freemius retries.
        $this->travel(32)->days();
        $this->sync();

        $grace = CarbonImmutable::now()->addDays(14);
        $this->assertSame(SubscriptionStatus::PastDue, $this->practice->subscription_status);
        $this->assertEquals($grace, $this->practice->grace_ends_at);
        Notification::assertSentToTimes($this->owner, PaymentFailed::class, 1);
        Notification::assertSentTo($this->owner, PaymentFailed::class, fn (PaymentFailed $mail) => $mail->graceEndsAt === $grace->toIso8601ZuluString());

        // Another event in the same spell keeps the grace and sends nothing.
        $this->travel(3)->days();
        $this->sync();
        $this->assertEquals($grace, $this->practice->grace_ends_at);
        Notification::assertSentToTimes($this->owner, PaymentFailed::class, 1);

        // The card is updated and paid: active again, and a later failure is told again.
        $this->fsLicenses[55]['expiration'] = self::fsDate(CarbonImmutable::now()->addMonth());
        $this->fsSubscriptions[55]['next_payment'] = $this->fsLicenses[55]['expiration'];
        $this->sync();
        $this->assertSame(SubscriptionStatus::Active, $this->practice->subscription_status);
        $this->assertNull($this->practice->grace_ends_at);
        $this->assertNull($this->practice->subscription_notices);

        $this->travel(32)->days();
        $this->sync();
        Notification::assertSentToTimes($this->owner, PaymentFailed::class, 2);
    }

    public function test_when_freemius_gives_up_the_grace_still_runs_then_the_practice_is_read_only(): void
    {
        $this->fsLicense(55);
        $this->linked($this->practice, 55);
        $this->travel(31)->days();
        $this->sync();
        $graceEnds = $this->practice->grace_ends_at;

        // Freemius' last retry failed: it cancels the license and the subscription.
        $this->travel(10)->days();
        $this->fsLicenses[55]['is_cancelled'] = true;
        $this->fsSubscriptions[55]['canceled_at'] = self::fsDate(CarbonImmutable::now());
        $this->fsSubscriptions[55]['next_payment'] = null;
        $this->sync();
        $this->assertSame(SubscriptionStatus::PastDue, $this->practice->subscription_status);
        $this->assertEquals($graceEnds, $this->practice->grace_ends_at);
        Notification::assertNotSentTo($this->owner, PracticeNowReadOnly::class);

        // After the grace: read-only from the grace's end, told once, the deletion counted from it.
        $this->travel(5)->days();
        $this->sync();
        $this->assertSame(SubscriptionStatus::Expired, $this->practice->subscription_status);
        $this->assertEquals($graceEnds, $this->practice->expired_at);
        Notification::assertSentToTimes($this->owner, PracticeNowReadOnly::class, 1);

        $this->sync();
        $this->assertEquals($graceEnds, $this->practice->expired_at, 'the read-only clock never moves');
        Notification::assertSentToTimes($this->owner, PracticeNowReadOnly::class, 1);
    }

    public function test_a_refund_that_cancels_the_license_makes_the_practice_read_only_at_once(): void
    {
        $this->fsLicense(55);
        $this->linked($this->practice, 55);
        $this->sync();

        $this->travel(2)->days();
        $this->fsLicenses[55]['is_cancelled'] = true;
        $this->fsSubscriptions[55]['canceled_at'] = self::fsDate(CarbonImmutable::now());
        $this->fsSubscriptions[55]['next_payment'] = null;
        $this->sync();

        $this->assertSame(SubscriptionStatus::Expired, $this->practice->subscription_status);
        $this->assertEquals(CarbonImmutable::now(), $this->practice->expired_at);
        $this->assertTrue($this->practice->subscription()->isReadOnly());
        Notification::assertSentTo($this->owner, PracticeNowReadOnly::class, fn (PracticeNowReadOnly $mail) => $mail->kind === PracticeNowReadOnly::PLAN);

        // The sweep finds nothing left to do, and sends nothing again.
        Artisan::call('subscriptions:sweep');
        Notification::assertSentToTimes($this->owner, PracticeNowReadOnly::class, 1);

        $this->travel(1)->days();
        $this->sync();
        $this->assertEquals(CarbonImmutable::now()->subDay(), $this->practice->expired_at);
    }

    public function test_an_expired_license_that_does_not_renew_is_read_only_since_its_expiration(): void
    {
        $this->fsLicense(55, subscription: ['canceled_at' => self::fsDate(CarbonImmutable::now()), 'next_payment' => null]);
        $this->linked($this->practice, 55);
        $this->sync();

        $this->travel(40)->days();
        $this->sync();

        $this->assertSame(SubscriptionStatus::Expired, $this->practice->subscription_status);
        $this->assertEquals(CarbonImmutable::parse($this->fsLicenses[55]['expiration'], 'UTC'), $this->practice->expired_at);
    }

    public function test_a_license_that_is_over_does_not_cut_a_running_trial_short(): void
    {
        $this->fsLicense(55, over: ['expiration' => self::fsDate(CarbonImmutable::now()->subDay())], subscription: false);
        $this->linked($this->practice, 55);

        $this->sync();

        $this->assertSame(SubscriptionStatus::Trialing, $this->practice->subscription_status);
        $this->assertNull($this->practice->plan);
        $this->assertTrue($this->practice->subscription()->isTrial());
    }

    public function test_a_plan_bought_after_the_trial_opens_the_practice_and_clears_what_the_sweep_left(): void
    {
        $this->practice->forceFill([
            'trial_ends_at' => CarbonImmutable::now()->subDays(20),
            'subscription_status' => SubscriptionStatus::Expired,
            'expired_at' => CarbonImmutable::now()->subDays(20),
            'subscription_notices' => ['read_only' => '2026-11-12T10:00:00Z', 'deletion_14' => '2026-11-20T10:00:00Z'],
        ])->save();
        $this->fsLicense(55);
        $this->linked($this->practice, 55);

        $this->sync();

        $this->assertSame(SubscriptionStatus::Active, $this->practice->subscription_status);
        $this->assertNull($this->practice->expired_at);
        $this->assertNull($this->practice->subscription_notices);
        $this->assertEquals(CarbonImmutable::now()->subDays(20), $this->practice->trial_ends_at);
    }

    public function test_a_plan_cancels_the_deletion_the_sweep_scheduled_but_not_the_owners_own(): void
    {
        $this->practice->forceFill([
            'trial_ends_at' => CarbonImmutable::now()->subDays(120),
            'subscription_status' => SubscriptionStatus::Expired,
            'expired_at' => CarbonImmutable::now()->subDays(91),
            'deletion_requested_at' => CarbonImmutable::now()->subDay(),
            'deletion_requested_by' => null,
            'deletes_at' => CarbonImmutable::now()->addDays(29),
        ])->save();
        $this->fsLicense(55);
        $this->linked($this->practice, 55);

        $this->sync();

        $this->assertNull($this->practice->deletes_at);
        $this->assertNull($this->practice->deletion_requested_at);
        $this->assertSame(['cause' => 'plan'], AuditLog::query()->where('event', AuditEvent::PracticeDeletionCancelled)->sole()->properties);
        Notification::assertSentTo($this->owner, PracticeDeletionCancelled::class);

        // The owner's own deletion is theirs to cancel.
        $other = User::factory()->onTrial()->create();
        $closing = $this->practiceOf($other);
        $closing->forceFill(['deletion_requested_at' => now(), 'deletion_requested_by' => $other->getKey(), 'deletes_at' => now()->addDays(30)])->save();
        $this->fsLicense(56, $other->email);
        $this->linked($closing, 56);

        app(FreemiusSync::class)->license(56);

        $this->assertNotNull($closing->refresh()->deletes_at);
        $this->assertSame(SubscriptionStatus::Active, $closing->subscription_status);
    }

    public function test_test_purchases_count_only_in_sandbox_mode(): void
    {
        $this->fsLicense(55, over: ['environment' => 1], subscription: ['environment' => 1]);
        $this->linked($this->practice, 55);

        $this->assertNull($this->sync());
        $this->assertSame(SubscriptionStatus::Trialing, $this->practice->subscription_status);

        config(['astrolabe.freemius.sandbox' => true]);
        $this->sync();
        $this->assertSame(SubscriptionStatus::Active, $this->practice->subscription_status);
    }

    public function test_an_unknown_plan_changes_nothing(): void
    {
        $this->fsLicense(55, over: ['plan_id' => 99999]);
        $this->linked($this->practice, 55);

        $this->assertNull($this->sync());

        $this->assertSame(SubscriptionStatus::Trialing, $this->practice->subscription_status);
        $this->assertNull($this->practice->plan);
        $this->assertSame(0, $this->changes());
    }

    public function test_an_older_license_of_the_practice_no_longer_touches_it(): void
    {
        $this->fsLicense(55);
        $this->fsLicense(56);
        $this->linked($this->practice, 55);
        $this->sync(55);

        // The practice moved to license 56; 55 runs out later.
        FreemiusPurchase::query()->create(['license_id' => 56, 'workspace_id' => $this->practice->getKey(), 'claimed_at' => now()]);
        $this->practice->forceFill(['freemius_license_id' => 56])->save();
        $this->fsLicenses[55]['is_cancelled'] = true;

        $this->assertNull($this->sync(55));
        $this->assertSame(SubscriptionStatus::Active, $this->practice->subscription_status);
    }

    public function test_payments_and_refunds_of_the_practices_licenses_are_copied_once(): void
    {
        $this->fsLicense(55);
        $this->fsLicense(66, over: ['user_id' => 9055]);
        $this->linked($this->practice, 55);
        $this->fsPayment(1001, 55, ['created' => '2026-11-02 10:00:00']);
        $this->fsPayment(1002, 55, ['type' => 'refund', 'gross' => -29, 'vat' => -5.8, 'bound_payment_id' => 1001, 'created' => '2026-11-03 10:00:00']);
        $this->fsPayment(1003, 55, ['type' => 'disputed']);
        $this->fsPayment(1004, 55, ['environment' => 1]);
        // The same buyer's license for another practice.
        $this->fsPayment(1005, 66);

        $this->sync();
        $this->sync();

        $payments = SubscriptionPayment::query()->withoutGlobalScopes()->orderBy('freemius_payment_id')->get();
        $this->assertSame([1001, 1002], $payments->pluck('freemius_payment_id')->all());
        $this->assertSame(['payment', 'refund'], $payments->pluck('type')->all());
        $this->assertSame(['29.00', '29.00'], $payments->pluck('gross')->all());
        $this->assertSame(['5.80', '5.80'], $payments->pluck('vat')->all());
        $this->assertSame(['monthly', 'monthly'], $payments->pluck('billing_cycle')->all());
        $this->assertSame(['professional', 'professional'], $payments->pluck('plan')->all());
        $this->assertSame([3480, 3480], $payments->map->totalCents()->all());
        $this->assertTrue($payments->every(fn (SubscriptionPayment $payment) => $payment->workspace_id === $this->practice->getKey()));
    }

    public function test_payments_that_cannot_be_read_do_not_undo_the_plan(): void
    {
        $this->fsLicense(55);
        $this->linked($this->practice, 55);
        $this->fsPayments[9055] = 'down';

        $this->sync();

        $this->assertSame(SubscriptionStatus::Active, $this->practice->subscription_status);
        $this->assertSame(0, DB::table('subscription_payments')->count());
    }

    public function test_a_deleted_license_counts_as_cancelled(): void
    {
        $this->fsLicense(55);
        $this->linked($this->practice, 55);
        $this->sync();
        unset($this->fsLicenses[55]);

        app(FreemiusSync::class)->deleted(55);

        $this->assertSame(SubscriptionStatus::Expired, $this->practice->refresh()->subscription_status);
        $this->assertSame(Plan::Professional, $this->practice->plan);
    }
}
