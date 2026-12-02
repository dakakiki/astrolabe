<?php

namespace Tests\Feature\Admin;

use App\Enums\AuditEvent;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\TrialEndingSoon;
use App\Notifications\TrialExtended;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\AddsWorkspaceMembers;
use Tests\TestCase;

/**
 * Extending a trial from the admin (docs/spec/07, "Trial"): 7 or 14 days, with the
 * password again and a reason, recorded and told to the astrologer. A running trial
 * grows from its end; an ended one opens again from now. Paid plans and closing
 * practices are not the admin's to change.
 */
class AdminExtendTrialTest extends TestCase
{
    use AddsWorkspaceMembers, RefreshDatabase;

    private User $admin;

    private User $astrologer;

    private Workspace $practice;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->travelTo('2026-12-02 10:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->astrologer = User::factory()->onTrial()->create();
        $this->practice = $this->astrologer->currentWorkspace;
    }

    /** As the admin from the SPA, with the password confirmed a moment ago — on the test's clock, which travels. */
    private function asAdmin(): static
    {
        config(['sanctum.stateful' => [parse_url(config('app.url'), PHP_URL_HOST)]]);

        return $this->withHeaders(['Referer' => config('app.url'), 'Origin' => config('app.url')])
            ->actingAs($this->admin)
            ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
    }

    private function extend(array $body = ['days' => 7, 'reason' => 'Asked for more time by email'], ?User $user = null)
    {
        return $this->asAdmin()->postJson('/api/v1/admin/astrologers/'.($user ?? $this->astrologer)->id.'/trial-extension', $body);
    }

    public function test_it_asks_for_the_password_again(): void
    {
        config(['sanctum.stateful' => [parse_url(config('app.url'), PHP_URL_HOST)]]);

        $this->withHeaders(['Referer' => config('app.url'), 'Origin' => config('app.url')])->actingAs($this->admin)
            ->postJson("/api/v1/admin/astrologers/{$this->astrologer->id}/trial-extension", ['days' => 7, 'reason' => 'x'])
            ->assertStatus(423);

        $this->assertEquals(now()->addDays(14)->toImmutable(), $this->practice->refresh()->trial_ends_at);
    }

    public function test_a_running_trial_grows_from_its_end(): void
    {
        $this->extend()
            ->assertOk()
            ->assertJsonPath('data.subscription.status', 'trialing')
            ->assertJsonPath('data.subscription.plan', null)
            ->assertJsonPath('data.subscription.trial_ends_at', now()->addDays(21)->toIso8601ZuluString());

        $this->assertEquals(now()->addDays(21)->toImmutable(), $this->practice->refresh()->trial_ends_at);

        $entry = AuditLog::query()->where('event', AuditEvent::TrialExtended)->sole();
        $this->assertSame($this->admin->id, $entry->user_id);
        $this->assertSame($this->astrologer->id, $entry->subject_id);
        $this->assertSame($this->practice->id, $entry->workspace_id);
        $this->assertSame(7, $entry->properties['days']);
        $this->assertSame('Asked for more time by email', $entry->properties['reason']);

        Notification::assertSentTo($this->astrologer, TrialExtended::class, fn (TrialExtended $mail) => $mail->days === 7
            && ! $mail->reopened
            && $mail->endsAt === now()->addDays(21)->toIso8601ZuluString());
    }

    public function test_an_ended_trial_opens_again_from_now_and_its_emails_go_again(): void
    {
        $this->travelTo(now()->addDays(11));
        $this->artisan('subscriptions:sweep')->assertSuccessful();
        Notification::assertSentToTimes($this->astrologer, TrialEndingSoon::class, 1);
        $this->travelTo(now()->addDays(5));
        $this->artisan('subscriptions:sweep')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Expired, $this->practice->refresh()->subscription_status);

        $this->extend(['days' => 14, 'reason' => 'Was ill during the trial'])
            ->assertOk()
            ->assertJsonPath('data.subscription.status', 'trialing')
            ->assertJsonPath('data.subscription.trial_ends_at', now()->addDays(14)->toIso8601ZuluString());

        $this->practice->refresh();
        $this->assertSame(SubscriptionStatus::Trialing, $this->practice->subscription_status);
        $this->assertNull($this->practice->expired_at);
        $this->assertNull($this->practice->subscription_notices);
        $this->assertTrue(AuditLog::query()->where('event', AuditEvent::TrialExtended)->sole()->properties['reopened']);
        Notification::assertSentTo($this->astrologer, TrialExtended::class, fn (TrialExtended $mail) => $mail->reopened);

        // The practice can be changed again …
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($this->astrologer)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.workspace.subscription.read_only', false);

        // … and "trial ends soon" comes again before the new end.
        $this->travelTo(now()->addDays(11));
        $this->artisan('subscriptions:sweep')->assertSuccessful();
        Notification::assertSentToTimes($this->astrologer, TrialEndingSoon::class, 2);
    }

    public function test_a_trial_past_its_end_but_not_yet_swept_also_opens_from_now(): void
    {
        $this->travelTo(now()->addDays(20));

        $this->extend()->assertOk()->assertJsonPath('data.subscription.trial_ends_at', now()->addDays(7)->toIso8601ZuluString());

        Notification::assertSentTo($this->astrologer, TrialExtended::class, fn (TrialExtended $mail) => $mail->reopened);
    }

    public function test_it_needs_7_or_14_days_and_a_reason(): void
    {
        $this->extend(['days' => 10, 'reason' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('days');
        $this->extend(['days' => 7])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->assertEquals(now()->addDays(14)->toImmutable(), $this->practice->refresh()->trial_ends_at);
        $this->assertSame(0, AuditLog::query()->where('event', AuditEvent::TrialExtended)->count());
    }

    public function test_paid_closing_or_missing_practices_and_admins_are_refused(): void
    {
        $paid = User::factory()->withWorkspace()->create();
        $this->extend(user: $paid)->assertStatus(409)->assertJsonPath('message', __('admin.paid_plan'));

        $member = $this->memberOf($paid);
        $this->extend(user: $member)->assertStatus(409)->assertJsonPath('message', __('admin.no_practice'));

        $this->practice->forceFill(['deletes_at' => now()->addDays(30), 'deletion_requested_at' => now()])->save();
        $this->extend()->assertStatus(409)->assertJsonPath('message', __('admin.practice_closing'));

        $this->extend(user: User::factory()->admin()->create())->assertForbidden();

        $this->assertSame(0, AuditLog::query()->where('event', AuditEvent::TrialExtended)->count());
        Notification::assertNothingSent();
    }

    public function test_the_list_shows_each_practices_trial_or_plan(): void
    {
        User::factory()->withWorkspace()->create();
        $ended = User::factory()->onTrial()->create();
        $ended->currentWorkspace->forceFill(['trial_ends_at' => CarbonImmutable::now()->subHour()])->save();

        $list = collect($this->actingAs($this->admin)->getJson('/api/v1/admin/astrologers')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame(['status' => 'trialing', 'plan' => null, 'trial_ends_at' => now()->addDays(14)->toIso8601ZuluString()], $list[$this->astrologer->id]['subscription']);
        $this->assertSame('active', $list->firstWhere('subscription.plan', 'professional')['subscription']['status']);
        // A trial that ended an hour ago reads as ended before the sweep stores it.
        $this->assertSame('expired', $list[$ended->id]['subscription']['status']);
    }
}
