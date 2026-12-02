<?php

namespace Tests\Feature\Subscription;

use App\Enums\AuditEvent;
use App\Enums\Plan;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\PracticeDeletionScheduled;
use App\Notifications\PracticeDeletionWarning;
use App\Notifications\PracticeNowReadOnly;
use App\Notifications\TrialEndingSoon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AddsWorkspaceMembers;
use Tests\TestCase;

/**
 * `subscriptions:sweep` (docs/spec/07, B1): an ended trial or plan is stored as read-only
 * and the owner told once; "trial ends soon" three days before; deletion warnings 14 and
 * 3 days before; after 90 days read-only the deletion is scheduled as in Phase 8b.
 */
class SweepTest extends TestCase
{
    use AddsWorkspaceMembers, RefreshDatabase;

    private User $owner;

    private Workspace $workspace;

    private CarbonImmutable $trialEnds;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->travelTo('2026-12-02 10:00:00');
        $this->owner = User::factory()->onTrial(['name' => 'Vega Astrology'])->create(['timezone' => 'Europe/Belgrade']);
        $this->workspace = $this->owner->currentWorkspace;
        $this->trialEnds = $this->workspace->trial_ends_at;
    }

    private function sweep(): void
    {
        $this->artisan('subscriptions:sweep')->assertSuccessful();
    }

    public function test_it_runs_every_hour_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains($event->command ?? '', 'subscriptions:sweep'));

        $this->assertNotNull($event);
        $this->assertSame('7 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_an_ended_trial_becomes_read_only_and_the_owner_hears_it_once(): void
    {
        $member = $this->memberOf($this->owner);
        $this->sweep();
        $this->assertSame(SubscriptionStatus::Trialing, $this->workspace->refresh()->subscription_status);

        $this->travelTo($this->trialEnds->addMinutes(5));
        $this->sweep();
        $this->sweep();

        $this->workspace->refresh();
        $this->assertSame(SubscriptionStatus::Expired, $this->workspace->subscription_status);
        $this->assertEquals($this->trialEnds, $this->workspace->expired_at);
        $this->assertArrayHasKey('read_only', $this->workspace->subscription_notices);

        Notification::assertSentToTimes($this->owner, PracticeNowReadOnly::class, 1);
        Notification::assertSentTo($this->owner, PracticeNowReadOnly::class, fn (PracticeNowReadOnly $mail) => $mail->kind === PracticeNowReadOnly::TRIAL
            && $mail->deletionOn === $this->trialEnds->addDays(90)->toIso8601ZuluString());
        // The owner's email: a member hears nothing about the plan.
        Notification::assertNotSentTo($member, PracticeNowReadOnly::class);

        $entry = AuditLog::query()->where('event', AuditEvent::SubscriptionExpired)->sole();
        $this->assertNull($entry->user_id);
        $this->assertSame($this->workspace->id, $entry->workspace_id);
        $this->assertSame('trialing', $entry->properties['from']);
    }

    public function test_a_cancelled_or_unpaid_plan_ends_on_its_own_day(): void
    {
        $cancelled = User::factory()->withWorkspace()->create()->currentWorkspace;
        $cancelled->forceFill(['plan' => Plan::Solo, 'subscription_status' => SubscriptionStatus::Cancelled, 'current_period_ends_at' => now()->subHour()])->save();
        $unpaid = User::factory()->withWorkspace()->create()->currentWorkspace;
        $unpaid->forceFill(['subscription_status' => SubscriptionStatus::PastDue, 'grace_ends_at' => now()->subMinute()])->save();
        $stillPaid = User::factory()->withWorkspace()->create()->currentWorkspace;
        $stillPaid->forceFill(['subscription_status' => SubscriptionStatus::Cancelled, 'current_period_ends_at' => now()->addDay()])->save();
        $active = User::factory()->withWorkspace()->create()->currentWorkspace;

        $this->sweep();

        $this->assertSame(SubscriptionStatus::Expired, $cancelled->refresh()->subscription_status);
        $this->assertEquals(now()->subHour()->toImmutable(), $cancelled->expired_at);
        $this->assertSame(SubscriptionStatus::Expired, $unpaid->refresh()->subscription_status);
        $this->assertSame(SubscriptionStatus::Cancelled, $stillPaid->refresh()->subscription_status);
        $this->assertSame(SubscriptionStatus::Active, $active->refresh()->subscription_status);
        $this->assertSame(2, AuditLog::query()->where('event', AuditEvent::SubscriptionExpired)->count());

        $owner = fn (Workspace $workspace) => $workspace->users()->first();
        Notification::assertSentTo($owner($cancelled), PracticeNowReadOnly::class, fn (PracticeNowReadOnly $mail) => $mail->kind === PracticeNowReadOnly::PLAN);
        Notification::assertSentTo($owner($unpaid), PracticeNowReadOnly::class, fn (PracticeNowReadOnly $mail) => $mail->kind === PracticeNowReadOnly::PLAN);
        Notification::assertNotSentTo($owner($stillPaid), PracticeNowReadOnly::class);
        Notification::assertNotSentTo($owner($active), PracticeNowReadOnly::class);
    }

    public function test_the_owner_hears_three_days_before_the_trial_ends_once_per_end(): void
    {
        $this->travelTo($this->trialEnds->subDays(3)->subMinute());
        $this->sweep();
        Notification::assertNotSentTo($this->owner, TrialEndingSoon::class);

        $this->travelTo($this->trialEnds->subDays(3));
        $this->sweep();
        $this->travel(1)->hour();
        $this->sweep();

        Notification::assertSentToTimes($this->owner, TrialEndingSoon::class, 1);
        Notification::assertSentTo($this->owner, TrialEndingSoon::class, fn (TrialEndingSoon $mail) => $mail->endsAt === $this->trialEnds->toIso8601ZuluString());
        $this->assertArrayHasKey('trial_ending', $this->workspace->refresh()->subscription_notices);
    }

    public function test_deletion_is_warned_of_14_and_3_days_ahead_then_scheduled_and_carried_out(): void
    {
        Storage::fake('attachments');
        Storage::fake('exports');
        $member = $this->memberOf($this->owner);
        $this->travelTo($this->trialEnds->addMinute());
        $this->sweep();
        $deletionOn = $this->trialEnds->addDays(90);

        $this->travelTo($deletionOn->subDays(14)->subMinute());
        $this->sweep();
        Notification::assertNotSentTo($this->owner, PracticeDeletionWarning::class);

        $this->travelTo($deletionOn->subDays(14));
        $this->sweep();
        $this->sweep();
        Notification::assertSentToTimes($this->owner, PracticeDeletionWarning::class, 1);
        Notification::assertSentTo($this->owner, PracticeDeletionWarning::class, fn (PracticeDeletionWarning $mail) => $mail->days === 14
            && $mail->deletionOn === $deletionOn->toIso8601ZuluString());

        $this->travelTo($deletionOn->subDays(3)->addHour());
        $this->sweep();
        Notification::assertSentToTimes($this->owner, PracticeDeletionWarning::class, 2);
        Notification::assertSentTo($this->owner, PracticeDeletionWarning::class, fn (PracticeDeletionWarning $mail) => $mail->days === 3);
        Notification::assertNotSentTo($member, PracticeDeletionWarning::class);

        // 90 days read-only: scheduled as in Phase 8b, by the system, every member told.
        $this->travelTo($deletionOn->addMinutes(10));
        $this->sweep();
        $this->sweep();

        $this->workspace->refresh();
        $this->assertTrue($this->workspace->isPendingDeletion());
        $this->assertNull($this->workspace->deletion_requested_by);
        $this->assertEquals(now()->addDays(30)->toImmutable(), $this->workspace->deletes_at);
        Notification::assertSentToTimes($this->owner, PracticeDeletionScheduled::class, 1);
        Notification::assertSentTo([$this->owner, $member], PracticeDeletionScheduled::class, fn (PracticeDeletionScheduled $mail) => $mail->unpaid);
        $entry = AuditLog::query()->where('event', AuditEvent::PracticeDeletionRequested)->sole();
        $this->assertNull($entry->user_id);
        $this->assertSame($this->workspace->id, $entry->workspace_id);

        // Cancelling would only leave it read-only for the next sweep: a plan keeps it.
        $this->actingAs($this->owner)->deleteJson('/api/v1/workspace/deletion')
            ->assertStatus(409)
            ->assertJsonPath('message', __('workspaces.deletion_needs_plan', ['days' => 90]));
        $this->assertTrue($this->workspace->refresh()->isPendingDeletion());

        $this->travel(30)->days();
        $this->app['auth']->forgetGuards();
        $this->artisan('data:prune')->assertSuccessful();
        $this->assertModelMissing($this->workspace);
    }

    public function test_a_late_sweep_sends_only_the_nearest_warning(): void
    {
        $this->travelTo($this->trialEnds->addMinute());
        $this->sweep();

        $this->travelTo($this->trialEnds->addDays(88));
        $this->sweep();
        $this->travel(1)->hour();
        $this->sweep();

        Notification::assertSentToTimes($this->owner, PracticeDeletionWarning::class, 1);
        Notification::assertSentTo($this->owner, PracticeDeletionWarning::class, fn (PracticeDeletionWarning $mail) => $mail->days === 2);
        $this->assertArrayHasKey('deletion_14', $this->workspace->refresh()->subscription_notices);
        $this->assertArrayHasKey('deletion_3', $this->workspace->subscription_notices);
    }

    public function test_a_practice_scheduled_for_deletion_is_left_alone(): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/workspace/deletion', ['password' => 'password'])->assertOk();
        $this->travelTo($this->trialEnds->addHour());

        $this->sweep();

        $this->assertSame(SubscriptionStatus::Trialing, $this->workspace->refresh()->subscription_status);
        $this->assertNull($this->workspace->expired_at);
        Notification::assertNotSentTo($this->owner, PracticeNowReadOnly::class);
        // The owner's own deletion can still be cancelled.
        $this->actingAs($this->owner)->deleteJson('/api/v1/workspace/deletion')->assertOk();
    }

    public function test_a_practice_marked_expired_without_a_day_starts_counting_now(): void
    {
        $this->workspace->forceFill(['plan' => Plan::Professional, 'subscription_status' => SubscriptionStatus::Expired, 'trial_ends_at' => null])->save();

        $this->sweep();
        $this->sweep();

        $this->assertEquals(now()->toImmutable(), $this->workspace->refresh()->expired_at);
        Notification::assertSentToTimes($this->owner, PracticeNowReadOnly::class, 1);
        Notification::assertSentTo($this->owner, PracticeNowReadOnly::class, fn (PracticeNowReadOnly $mail) => $mail->kind === PracticeNowReadOnly::PLAN);
    }

    public function test_an_unconfirmed_owner_gets_nothing(): void
    {
        $this->owner->forceFill(['email_verified_at' => null])->save();
        $this->travelTo($this->trialEnds->addMinute());

        $this->sweep();

        $this->assertSame(SubscriptionStatus::Expired, $this->workspace->refresh()->subscription_status);
        Notification::assertNothingSentTo($this->owner);
    }

    public function test_a_queued_email_that_is_no_longer_true_is_not_sent(): void
    {
        $soon = new TrialEndingSoon('Vega Astrology', $this->trialEnds->toIso8601ZuluString(), $this->workspace->id);
        $this->assertTrue($soon->shouldSend($this->owner, 'mail'));

        // The operator extended the trial in between.
        $this->workspace->forceFill(['trial_ends_at' => $this->trialEnds->addDays(7)])->save();
        $this->assertFalse($soon->shouldSend($this->owner, 'mail'));

        $readOnly = new PracticeNowReadOnly('Vega Astrology', PracticeNowReadOnly::TRIAL, now()->addDays(90)->toIso8601ZuluString(), $this->workspace->id);
        $this->assertFalse($readOnly->shouldSend($this->owner, 'mail'));
    }

    public function test_the_emails_say_the_day_on_the_owners_clock_and_lead_to_the_plans(): void
    {
        // 23:30 UTC is already the next day in Belgrade.
        $ends = CarbonImmutable::parse('2026-12-16 23:30:00', 'UTC');

        $soon = (new TrialEndingSoon('Vega Astrology', $ends->toIso8601ZuluString()))->toMail($this->owner);
        $this->assertSame('Your AstroLabe trial ends on December 17, 2026', $soon->subject);
        $this->assertSame(url('/settings/plan'), $soon->actionUrl);

        $readOnly = (new PracticeNowReadOnly('Vega Astrology', PracticeNowReadOnly::PLAN, $ends->toIso8601ZuluString()))->toMail($this->owner);
        $this->assertSame('Your AstroLabe plan has ended', $readOnly->subject);
        $this->assertStringContainsString('December 17, 2026', implode(' ', $readOnly->outroLines));

        $warning = (new PracticeDeletionWarning('Vega Astrology', 14, $ends->toIso8601ZuluString()))->toMail($this->owner);
        $this->assertSame('Your practice will be scheduled for deletion on December 17, 2026', $warning->subject);
        $this->assertSame(url('/settings/plan'), $warning->actionUrl);
    }
}
