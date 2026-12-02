<?php

namespace Tests\Feature\Subscription;

use App\Enums\Plan;
use App\Enums\SubscriptionStatus;
use App\Events\Appointments\AppointmentBooked;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Note;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\AppointmentReminder;
use App\Notifications\PortalBookingNotice;
use App\Notifications\TasksDueToday;
use App\Support\Notifications\ClientRecipient;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithPortal;
use Tests\TestCase;

/**
 * A practice whose trial or plan is over is read-only (docs/spec/07, "Subscription status
 * i pristup"): everything can be seen, exported and deleted, nothing added or changed —
 * the person's own settings and the Feedback button aside. The portal is closed and its
 * clients paused, and no reminder or morning email goes out; choosing a plan brings it
 * all back.
 */
class ReadOnlyPracticeTest extends TestCase
{
    use InteractsWithPortal, RefreshDatabase;

    private User $owner;

    private Workspace $practice;

    private Client $ana;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 2 December 2026, 11:00 in Belgrade.
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'UTC'));

        $this->owner = User::factory()->onTrial()->create(['timezone' => 'Europe/Belgrade']);
        $this->practice = Workspace::query()->findOrFail($this->owner->current_workspace_id);
        $this->ana = Client::factory()->inWorkspace($this->practice->id)->create([
            'first_name' => 'Ana',
            'last_name' => 'Marković',
            'email' => 'ana@example.com',
        ]);
    }

    /** The trial ran out a minute ago; the hourly sweep has not stored it yet. */
    private function endTheTrial(): void
    {
        $this->practice->forceFill(['trial_ends_at' => now()->subMinute()])->save();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function api(string $method, string $uri, array $data = [], ?User $as = null): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($as ?? $this->owner)->json($method, '/api/v1/'.$uri, $data);
    }

    private function assertReadOnly(TestResponse $response, string $what): void
    {
        $this->assertSame(403, $response->status(), $what);
        $response->assertJsonPath('code', 'practice_read_only')
            ->assertJsonPath('message', __('subscription.read_only'));
    }

    public function test_after_the_trial_every_change_is_refused_with_the_reason_and_everything_reads(): void
    {
        $appointment = Appointment::factory()->forClient($this->ana, $this->owner)->at('2026-12-04 09:00')->create();
        $note = Note::factory()->forClient($this->ana, $this->owner)->create();
        $this->endTheTrial();

        $writes = [
            ['POST', 'clients', ['first_name' => 'Eva']],
            ['PATCH', "clients/{$this->ana->id}", ['first_name' => 'Anna']],
            ['PUT', "clients/{$this->ana->id}/birth-details", []],
            ['POST', "clients/{$this->ana->id}/archive", []],
            ['POST', "clients/{$this->ana->id}/portal/invitation", []],
            ['POST', 'appointments', []],
            ['PATCH', "appointments/{$appointment->id}", []],
            ['POST', "appointments/{$appointment->id}/cancel", []],
            ['POST', 'consultations', []],
            ['PATCH', "notes/{$note->id}", ['title' => 'Changed']],
            ['POST', 'tasks', []],
            ['POST', 'payments', []],
            ['POST', 'services', []],
            ['POST', 'attachments', []],
            ['PATCH', 'workspace', ['name' => 'Another name']],
            ['PUT', 'availability', []],
            ['PUT', 'booking-policy', []],
        ];

        foreach ($writes as [$method, $uri, $data]) {
            $this->assertReadOnly($this->api($method, $uri, $data), "{$method} {$uri}");
        }

        $ana = Client::withoutGlobalScopes()->findOrFail($this->ana->id);
        $this->assertSame('Ana', $ana->first_name);
        $this->assertSame('active', $ana->status->value);
        $this->assertSame(1, Client::withoutGlobalScopes()->count());

        foreach (['clients', "clients/{$this->ana->id}", "clients/{$this->ana->id}/timeline", 'appointments?from=2026-12-01&to=2026-12-31',
            "notes/{$note->id}", 'tasks', 'payments/summary', 'dashboard', 'workspace'] as $uri) {
            $this->assertSame(200, $this->api('GET', $uri)->status(), "GET {$uri}");
        }

        $this->api('GET', 'me')
            ->assertJsonPath('data.workspace.subscription.status', 'expired')
            ->assertJsonPath('data.workspace.subscription.read_only', true)
            ->assertJsonPath('data.workspace.subscription.read_only_since', '2026-12-02T09:59:00Z');
    }

    public function test_a_client_can_still_be_erased_on_request_while_the_practice_is_read_only(): void
    {
        $this->endTheTrial();

        $this->api('DELETE', "clients/{$this->ana->id}", ['confirmation' => 'Ana Marković'])->assertNoContent();

        $this->assertSame(0, Client::withoutGlobalScopes()->withTrashed()->count());
    }

    public function test_the_export_the_deletion_the_terms_and_the_persons_own_settings_stay_open(): void
    {
        Queue::fake();
        Notification::fake();
        $this->endTheTrial();

        $this->api('POST', 'workspace/exports')->assertCreated();

        $this->api('POST', 'feedback', ['category' => 'bug', 'message' => 'The plan page does not open.'])->assertCreated();
        $this->api('PUT', 'notification-preferences', ['reminder_minutes' => 120])->assertOk();
        $this->api('POST', 'notification-preferences/test')->assertStatus(202);
        $this->api('POST', 'notifications/read-all')->assertOk();
        // Reaches the controller: there is no such notification.
        $this->api('POST', 'notifications/999999/read')->assertNotFound();

        // Accepting new terms is not refused either (here it lacks the documents).
        $this->api('POST', 'legal/acceptances')->assertUnprocessable();

        $this->api('POST', 'workspace/deletion', ['password' => 'password'])->assertOk();
        $this->api('DELETE', 'workspace/deletion')->assertOk();
    }

    public function test_a_paid_plan_that_ran_out_is_read_only_too_and_a_plan_opens_it_again(): void
    {
        $this->practice->forceFill(['plan' => Plan::Professional, 'trial_ends_at' => null])->save();

        $ended = [
            // Cancelled, and the paid period is over.
            ['subscription_status' => SubscriptionStatus::Cancelled, 'current_period_ends_at' => now()->subDay(), 'grace_ends_at' => null],
            // A renewal failed and the 14 days of grace are over.
            ['subscription_status' => SubscriptionStatus::PastDue, 'current_period_ends_at' => null, 'grace_ends_at' => now()->subHour()],
            // As the hourly sweep stores it.
            ['subscription_status' => SubscriptionStatus::Expired, 'grace_ends_at' => null, 'expired_at' => now()->subDays(3)],
        ];

        foreach ($ended as $attributes) {
            $this->practice->forceFill($attributes)->save();

            $this->assertReadOnly($this->api('POST', 'clients', ['first_name' => 'Eva']), $attributes['subscription_status']->value);
            $this->api('GET', 'me')->assertJsonPath('data.workspace.subscription.read_only', true);
        }

        $this->practice->forceFill(['subscription_status' => SubscriptionStatus::Active, 'expired_at' => null])->save();

        $this->api('POST', 'clients', ['first_name' => 'Eva'])->assertCreated();
        $this->assertSame(2, Client::withoutGlobalScopes()->count());
    }

    public function test_the_portal_closes_and_its_clients_are_paused_until_a_plan_is_chosen(): void
    {
        $this->practice->forceFill(['plan' => Plan::Professional, 'subscription_status' => SubscriptionStatus::Active, 'trial_ends_at' => null])->save();
        $user = $this->portalUserFor($this->ana);
        $this->signInToPortal($user);
        $this->portal('GET', 'home')->assertOk();

        $this->practice->forceFill(['subscription_status' => SubscriptionStatus::Cancelled, 'current_period_ends_at' => now()->subDay()])->save();

        $this->portal('GET', 'home')->assertForbidden()->assertJsonPath('code', 'portal_no_access');
        $this->assertNull(ClientRecipient::access($this->practice->id, $this->ana->id));

        $this->practice->forceFill(['subscription_status' => SubscriptionStatus::Active, 'current_period_ends_at' => null])->save();

        $this->portal('GET', 'home')->assertOk();
        $this->assertNotNull(ClientRecipient::access($this->practice->id, $this->ana->id));
    }

    public function test_no_reminder_morning_email_or_booking_notice_comes_from_a_read_only_practice(): void
    {
        $paid = User::factory()->withWorkspace()->create(['timezone' => 'Europe/Belgrade']);
        $theirs = Client::factory()->inWorkspace($paid->current_workspace_id)->create();

        $ours = Appointment::factory()->forClient($this->ana, $this->owner)->at('2026-12-04 09:00')->create();
        $other = Appointment::factory()->forClient($theirs, $paid)->at('2026-12-04 09:00')->create();
        DB::table('appointments')->update(['remind_at' => now()->subMinute()]);

        foreach ([$this->owner, $paid] as $user) {
            Task::factory()->create([
                'workspace_id' => $user->current_workspace_id,
                'assigned_user_id' => $user->id,
                'created_by' => $user->id,
                'due_date' => '2026-12-02',
                'timezone' => 'Europe/Belgrade',
                'due_at' => Task::deadline('2026-12-02', null, 'Europe/Belgrade'),
            ]);
        }
        DB::table('users')->update(['next_digest_at' => now()->subMinute()]);

        $this->endTheTrial();
        Notification::fake();

        $this->artisan('notifications:send-reminders')->assertSuccessful();
        $this->artisan('notifications:send-digests')->assertSuccessful();
        AppointmentBooked::dispatch($ours);

        Notification::assertNothingSentTo($this->owner);
        Notification::assertSentToTimes($paid, AppointmentReminder::class, 1);
        Notification::assertSentToTimes($paid, TasksDueToday::class, 1);

        // A booking notice already queued is dropped when its turn comes.
        $this->assertFalse(PortalBookingNotice::booked($ours)->shouldSend($this->owner, 'mail'));
        $this->assertTrue(PortalBookingNotice::booked($other)->shouldSend($paid, 'mail'));
    }
}
