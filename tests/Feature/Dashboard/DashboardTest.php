<?php

namespace Tests\Feature\Dashboard;

use App\Astrology\Contracts\EphemerisEngine;
use App\Astrology\Support\JulianDay;
use App\Enums\AppointmentStatus;
use App\Enums\BookingSource;
use App\Enums\CelestialBody;
use App\Enums\ClientStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AddsWorkspaceMembers;
use Tests\TestCase;

/**
 * The start screen (docs/spec/02, "Dashboard"): the viewer's day and week.
 */
class DashboardTest extends TestCase
{
    use AddsWorkspaceMembers, RefreshDatabase;

    private User $user;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 5 October 2026, 12:00 in Belgrade.
        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00:00', 'UTC'));

        $this->user = User::factory()->withWorkspace()->create(['timezone' => 'Europe/Belgrade']);
        $this->client = Client::factory()->inWorkspace($this->user->current_workspace_id)->create([
            'first_name' => 'Ana',
            'last_name' => 'Marković',
        ]);
    }

    private function appointment(string $utcStart, array $state = [], ?User $astrologer = null): Appointment
    {
        return Appointment::factory()->forClient($this->client, $astrologer ?? $this->user)->at($utcStart)->create($state);
    }

    public function test_the_viewers_appointments_today_and_in_the_week_ahead(): void
    {
        $morning = $this->appointment('2026-10-05 07:00', ['status' => AppointmentStatus::Completed]);
        $afternoon = $this->appointment('2026-10-05 13:00');
        $this->appointment('2026-10-05 15:00', ['status' => AppointmentStatus::Cancelled, 'cancellation_reason' => 'Ill']);
        $this->appointment('2026-10-05 16:00', [], $this->memberOf($this->user));
        $tomorrow = $this->appointment('2026-10-06 08:00');
        $nextMonday = $this->appointment('2026-10-12 08:00');
        $this->appointment('2026-10-13 08:00');
        $this->appointment('2026-10-07 08:00', ['status' => AppointmentStatus::Cancelled, 'cancellation_reason' => 'Moved']);

        $response = $this->actingAs($this->user)->getJson('/api/v1/dashboard')->assertOk();

        $response->assertJsonPath('data.today', '2026-10-05')
            ->assertJsonPath('data.timezone', 'Europe/Belgrade')
            ->assertJsonPath('data.counts.appointments_today', 2)
            ->assertJsonPath('data.counts.appointments_upcoming', 2);

        $this->assertSame([$morning->id, $afternoon->id], array_column($response->json('data.appointments.today'), 'id'));
        $this->assertSame([$tomorrow->id, $nextMonday->id], array_column($response->json('data.appointments.upcoming'), 'id'));
        $response->assertJsonPath('data.appointments.today.1.client.full_name', 'Ana Marković');
        $response->assertJsonMissingPath('data.appointments.today.0.notes');
    }

    public function test_the_viewers_portal_requests_waiting_for_an_answer(): void
    {
        $requested = ['status' => AppointmentStatus::Requested, 'booking_source' => BookingSource::Portal, 'client_note' => 'Career'];
        $later = $this->appointment('2026-11-20 09:00', $requested);
        $soon = $this->appointment('2026-10-06 09:00', $requested);
        $this->appointment('2026-10-05 08:00', $requested); // already begun
        $this->appointment('2026-10-07 09:00', $requested, $this->memberOf($this->user));
        $this->appointment('2026-10-08 09:00', ['booking_source' => BookingSource::Portal]);
        $this->appointment('2026-10-09 09:00', [
            'status' => AppointmentStatus::Cancelled, 'declined_at' => now(), 'booking_source' => BookingSource::Portal,
        ]);

        $response = $this->actingAs($this->user)->getJson('/api/v1/dashboard')->assertOk();

        // The viewer's own, still ahead, soonest first — however far ahead.
        $this->assertSame([$soon->id, $later->id], array_column($response->json('data.requests'), 'id'));
        $response->assertJsonPath('data.counts.appointments_requested', 2)
            ->assertJsonPath('data.requests.0.status', 'requested')
            ->assertJsonPath('data.requests.0.booking_source', 'portal')
            ->assertJsonPath('data.requests.0.client.full_name', 'Ana Marković')
            ->assertJsonMissingPath('data.requests.0.client_note')
            // A request is not a scheduled appointment: the week ahead lists only those.
            ->assertJsonPath('data.counts.appointments_upcoming', 1);
    }

    public function test_the_viewers_overdue_todays_and_upcoming_tasks(): void
    {
        $task = fn (string $title, ?User $owner = null) => Task::factory()
            ->forClient($this->client, $owner ?? $this->user)
            ->state(['title' => $title]);

        $task('Late')->due('2026-10-02')->create();
        $task('Today')->due('2026-10-05', '18:00')->create();
        $task('Sunday')->due('2026-10-11')->create();
        $task('Next month')->due('2026-11-02')->create();
        $task('Whenever')->create();
        $task('Done')->due('2026-10-01')->done()->create();
        $task('Unassigned')->due('2026-10-05')->create(['assigned_user_id' => null]);
        $task('A colleague\'s', $this->memberOf($this->user))->due('2026-10-01')->create();

        $response = $this->actingAs($this->user)->getJson('/api/v1/dashboard')->assertOk();

        $titles = fn (string $list) => array_column($response->json("data.tasks.{$list}"), 'title');
        $this->assertSame(['Late'], $titles('overdue'));
        $this->assertSame(['Today', 'Unassigned'], $titles('today'));
        $this->assertSame(['Sunday'], $titles('upcoming'));

        $response->assertJsonPath('data.counts.tasks_open', 6)
            ->assertJsonPath('data.counts.tasks_overdue', 1)
            ->assertJsonPath('data.counts.tasks_today', 2)
            ->assertJsonPath('data.tasks.overdue.0.client.full_name', 'Ana Marković')
            ->assertJsonPath('data.tasks.overdue.0.due_state', 'overdue');
    }

    public function test_recently_active_clients_and_new_files(): void
    {
        $member = $this->memberOf($this->user);

        $this->actingAs($this->user)->postJson('/api/v1/attachments', [
            'client_id' => $this->client->id, 'kind' => 'link', 'url' => 'https://example.com/recording', 'visibility' => 'team',
        ])->assertCreated();
        $this->actingAs($member)->postJson('/api/v1/attachments', [
            'client_id' => $this->client->id, 'kind' => 'link', 'url' => 'https://example.com/private', 'visibility' => 'private',
        ])->assertCreated();

        $this->client->forceFill(['last_activity_at' => now()->subDays(3)])->save();
        $recent = Client::factory()->inWorkspace($this->user->current_workspace_id)->create(['last_activity_at' => now()->subHour()]);
        Client::factory()->inWorkspace($this->user->current_workspace_id)->create([
            'status' => ClientStatus::Archived,
            'last_activity_at' => now(),
        ]);

        $response = $this->actingAs($this->user)->getJson('/api/v1/dashboard')->assertOk();

        $this->assertSame([$recent->id, $this->client->id], array_column($response->json('data.recent_clients'), 'id'));
        $response->assertJsonCount(1, 'data.recent_files')
            ->assertJsonPath('data.recent_files.0.url', 'https://example.com/recording')
            ->assertJsonPath('data.recent_files.0.client.full_name', 'Ana Marković')
            ->assertJsonPath('data.counts.clients_active', 2)
            ->assertJsonPath('data.counts.clients_total', 3)
            ->assertJsonPath('data.counts.clients_new_this_month', 3);
    }

    public function test_clients_whose_chart_cannot_be_drawn_yet(): void
    {
        $birth = [
            'birth_date' => '1985-07-15',
            'birth_time' => '14:30',
            'time_accuracy' => 'exact',
            'birth_place' => 'Novi Sad',
            'birth_country_code' => 'RS',
            'latitude' => 45.25167,
            'longitude' => 19.83694,
            'birth_timezone' => 'Europe/Belgrade',
        ];
        $add = fn (string $name, ?array $birth) => $this->actingAs($this->user)->postJson('/api/v1/clients', array_filter([
            'first_name' => $name,
            'birth' => $birth,
        ]))->assertCreated()->json('data.id');

        $add('Complete', $birth);
        $add('Time unknown', ['time_accuracy' => 'unknown', 'birth_time' => null] + $birth);
        $noPlace = $add('No place', ['time_accuracy' => 'approximate', 'latitude' => null, 'longitude' => null, 'birth_timezone' => null, 'birth_place' => 'Somewhere'] + $birth);

        // Ana (from setUp) has no birth data at all; an archived client is left out.
        Client::factory()->inWorkspace($this->user->current_workspace_id)->create(['status' => ClientStatus::Archived]);

        $response = $this->actingAs($this->user)->getJson('/api/v1/dashboard')->assertOk();

        $this->assertEqualsCanonicalizing(
            [$this->client->id, $noPlace],
            array_column($response->json('data.incomplete_birth_data'), 'id'),
        );
        $response->assertJsonPath('data.counts.incomplete_birth_data', 2);
    }

    public function test_slow_transits_for_the_clients_seen_this_week(): void
    {
        $withChart = Client::withoutGlobalScopes()->findOrFail($this->actingAs($this->user)->postJson('/api/v1/clients', [
            'first_name' => 'Vera',
            'birth' => [
                'birth_date' => '1985-07-15', 'birth_time' => '14:30', 'time_accuracy' => 'exact',
                'birth_place' => 'Novi Sad', 'birth_country_code' => 'RS',
                'latitude' => 45.25167, 'longitude' => 19.83694, 'birth_timezone' => 'Europe/Belgrade',
            ],
        ])->json('data.id'));
        $sun = collect($this->actingAs($this->user)->getJson("/api/v1/clients/{$withChart->id}/chart")->json('data.positions'))
            ->firstWhere('body', 'sun')['longitude'];

        $appointment = Appointment::factory()->forClient($withChart, $this->user)->at('2026-10-08 09:00')->create();
        Appointment::factory()->forClient($withChart, $this->user)->at('2026-10-09 09:00')->create();
        // Ana has no birth data; a colleague's client is not on this dashboard.
        $this->appointment('2026-10-07 09:00');
        Appointment::factory()->forClient($withChart, $this->memberOf($this->user))->at('2026-10-07 11:00')->create();

        // Saturn 0.4° from squaring the natal Sun, Jupiter 1.5° from a trine (too wide here),
        // Mars exactly conjunct (too fast to matter here).
        $now = JulianDay::fromMoment(CarbonImmutable::parse('2026-10-05 10:00', 'UTC'));
        app(EphemerisEngine::class)
            ->fix(CelestialBody::Saturn, $sun + 90.4, -0.03, $now)
            ->fix(CelestialBody::Jupiter, $sun + 121.5, 0.1, $now)
            ->fix(CelestialBody::Mars, $sun, 0.6, $now);

        $response = $this->actingAs($this->user)->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.transits.moment', '2026-10-05T10:00:00Z')
            ->assertJsonCount(1, 'data.transits.clients')
            ->assertJsonPath('data.transits.clients.0.client.full_name', $withChart->fullName())
            ->assertJsonPath('data.transits.clients.0.appointment.id', $appointment->id);

        $contacts = collect($response->json('data.transits.clients.0.contacts'));
        $this->assertSame(['saturn:square:sun'], $contacts->map(fn ($c) => "{$c['transit']}:{$c['type']}:{$c['natal']}")->all());
        $this->assertTrue($contacts[0]['applying']);
        $this->assertNotEmpty($contacts[0]['exact']);

        // The wheel beside the list: the client's natal chart inside, the sky at that moment outside.
        $natal = $response->json('data.transits.clients.0.natal');
        $this->assertSame(['positions', 'moon_range', 'houses', 'angles'], array_keys($natal));
        $this->assertEqualsWithDelta($sun, collect($natal['positions'])->firstWhere('body', 'sun')['longitude'], 1e-6);
        $this->assertCount(12, $natal['houses']['cusps']);
        $this->assertArrayHasKey('asc', $natal['angles']);

        $saturn = collect($response->json('data.transits.clients.0.positions'))->firstWhere('body', 'saturn');
        $this->assertSame(['body', 'longitude', 'retrograde', 'house'], array_keys($saturn));
        $this->assertEqualsWithDelta(fmod($sun + 90.4, 360), $saturn['longitude'], 1e-6);
        $this->assertTrue($saturn['retrograde']);
    }

    public function test_a_new_practice_gets_an_empty_dashboard(): void
    {
        $fresh = User::factory()->withWorkspace()->create();

        $this->actingAs($fresh)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.appointments.today', [])
            ->assertJsonPath('data.recent_files', [])
            ->assertJsonPath('data.incomplete_birth_data', [])
            ->assertJsonPath('data.transits.clients', [])
            ->assertJsonPath('data.counts.clients_total', 0);
    }
}
