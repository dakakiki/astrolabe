<?php

namespace Tests\Feature\Portal;

use App\Enums\AppointmentStatus;
use App\Enums\AuditEvent;
use App\Enums\BookingSource;
use App\Enums\ClientStatus;
use App\Enums\LocationType;
use App\Enums\Plan;
use App\Enums\PortalAccessStatus;
use App\Events\Appointments\AppointmentBooked;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\PortalAccess;
use App\Models\PortalUser;
use App\Models\PublicBookingRequest;
use App\Models\Service;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\PublicBookingConfirmation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithPortal;
use Tests\TestCase;

/**
 * The practice's public booking page (docs/spec/12, "Javna stranica za zakazivanje"):
 * someone who is not a client yet picks a service and a free time, gives a name, an
 * address and a message, and confirms the address with the emailed link or code. Only
 * then is there a client (status lead, with portal access) and a booking request — always
 * a request, whatever the policy says. Asking books and creates nothing.
 *
 * Monday 19 October 2026, 08:00 in Belgrade; the owner works Tuesdays 09:00–13:00 there.
 */
class PublicBookingTest extends TestCase
{
    use BookingFixtures, InteractsWithPortal, RefreshDatabase;

    private const START = '2026-10-20T08:30:00Z';

    private User $vega;

    private Workspace $practice;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-19 06:00:00', 'UTC'));
        Event::fake([AppointmentBooked::class]);
        Notification::fake();

        $this->vega = User::factory()->withWorkspace(['name' => 'Vega Practice'])->create();
        $this->practice = $this->vega->currentWorkspace()->firstOrFail();
        $this->service = Service::factory()->bookable()->inWorkspace($this->practice->id)->create([
            'name' => 'Natal reading',
            'duration_minutes' => 60,
            'location_type' => LocationType::Either,
        ]);
        $this->bookingPolicy($this->vega, ['public_page' => true, 'client_note' => 'Half the price a week before.']);
        $this->workingWeek($this->vega, [2 => [['09:00', '13:00']]]);
    }

    private function page(string $path = ''): TestResponse
    {
        return $this->portal('GET', "book/{$this->practice->slug}{$path}");
    }

    /** @param array<string, mixed> $data */
    private function ask(array $data = []): TestResponse
    {
        return $this->portal('POST', "book/{$this->practice->slug}/requests", $data + [
            'service_id' => $this->service->id,
            'starts_at' => self::START,
            'location_type' => 'in_person',
            'first_name' => 'Nina',
            'last_name' => 'Novak',
            'email' => 'Nina@Example.com',
            'message' => 'First time — I would like to talk about work.',
            'timezone' => 'Europe/Belgrade',
        ]);
    }

    /** The link token and code from the newest confirmation email. */
    private function emailed(): PublicBookingConfirmation
    {
        $sent = null;
        Notification::assertSentOnDemand(PublicBookingConfirmation::class, function (PublicBookingConfirmation $mail) use (&$sent) {
            $sent = $mail;

            return true;
        });

        return $sent;
    }

    private function tokenOf(PublicBookingConfirmation $mail): string
    {
        return (fn () => $this->token)->call($mail);
    }

    private function codeOf(PublicBookingConfirmation $mail): string
    {
        return (fn () => $this->code)->call($mail);
    }

    public function test_the_page_shows_the_practice_its_bookable_services_and_terms(): void
    {
        Service::factory()->bookable()->inactive()->inWorkspace($this->practice->id)->create(['name' => 'Retired']);
        Service::factory()->inWorkspace($this->practice->id)->create(['name' => 'Private mentoring']);

        $this->page()
            ->assertOk()
            ->assertJsonPath('data.practice.name', 'Vega Practice')
            ->assertJsonPath('data.client_note', 'Half the price a week before.')
            ->assertJsonPath('data.practice_timezone', 'Europe/Belgrade')
            ->assertJsonPath('data.confirm_minutes', 30)
            ->assertJsonPath('data.services.0.name', 'Natal reading')
            ->assertJsonCount(1, 'data.services');

        $this->assertContains(self::START, $this->starts($this->page("/slots?service_id={$this->service->id}")));
    }

    public function test_the_page_is_not_found_unless_everything_it_needs_is_on(): void
    {
        $this->portal('GET', 'book/no-such-practice')->assertNotFound();

        // The owner has not switched the page on (or booking is off).
        $this->bookingPolicy($this->vega, ['public_page' => false]);
        $this->page()->assertNotFound();
        $this->bookingPolicy($this->vega, ['public_page' => true, 'enabled' => false]);
        $this->page()->assertNotFound();
        $this->ask()->assertNotFound();
        $this->bookingPolicy($this->vega, ['enabled' => true]);
        $this->page()->assertOk();

        // The portal's plan (docs/spec/07): not on Solo, not in the trial, not read-only, not closing.
        $this->practice->forceFill(['plan' => Plan::Solo])->save();
        $this->page()->assertNotFound();
        $this->practice->forceFill(['plan' => Plan::Professional, 'deletes_at' => now()->addDays(30)])->save();
        $this->page()->assertNotFound();
        $this->page("/slots?service_id={$this->service->id}")->assertNotFound();
        $this->practice->forceFill(['deletes_at' => null])->save();

        // A suspended owner: nobody to book with.
        $this->vega->forceFill(['suspended_at' => now()])->save();
        $this->page()->assertNotFound();
    }

    public function test_asking_emails_a_link_and_code_and_books_nothing_yet(): void
    {
        $this->ask()
            ->assertAccepted()
            ->assertJsonPath('data.email', 'nina@example.com');

        $mail = $this->emailed();
        $this->assertSame('Vega Practice', $mail->practice);
        Notification::assertSentOnDemand(PublicBookingConfirmation::class, fn ($n, $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'nina@example.com');

        // Nothing exists yet: no account, no client, no appointment — only the request.
        $this->assertSame(0, PortalUser::query()->count());
        $this->assertSame(0, Client::withoutGlobalScopes()->count());
        $this->assertSame(0, Appointment::withoutGlobalScopes()->count());
        $request = PublicBookingRequest::query()->sole();
        $this->assertSame('nina@example.com', $request->email);
        $this->assertSame(self::START, $request->starts_at->toIso8601ZuluString());
        $this->assertNull($request->used_at);
        $this->assertSame(1, AuditLog::query()->where('event', AuditEvent::PublicBookingRequested)->count());

        // The email carries only the practice's words — never the name or the message typed.
        $rendered = (string) $mail->toMail(new AnonymousNotifiable)->render();
        $this->assertStringContainsString('Vega Practice', $rendered);
        $this->assertStringContainsString('Natal reading', $rendered);
        $this->assertStringContainsString($this->codeOf($mail), $rendered);
        $this->assertStringContainsString('/booking-request#'.$this->tokenOf($mail), $rendered);
        $this->assertStringNotContainsString('Nina', $rendered);
        $this->assertStringNotContainsString('First time', $rendered);
        // 08:30 UTC is 10:30 in Belgrade, the zone the person asked in.
        $this->assertStringContainsString('10:30 AM', $rendered);
        $this->assertStringContainsString('11:30 AM (Europe/Belgrade)', $rendered);
    }

    public function test_asking_checks_what_is_asked(): void
    {
        $this->ask(['email' => 'not an address', 'first_name' => '', 'timezone' => 'Mars/Olympus', 'starts_at' => '2026-10-20 10:30'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'first_name', 'timezone', 'starts_at']);

        // A service the page does not offer is not found; a time that is not free is a 409 with free times.
        $private = Service::factory()->inWorkspace($this->practice->id)->create();
        $this->ask(['service_id' => $private->id])->assertNotFound();
        $this->ask(['starts_at' => '2026-10-20T12:30:00Z'])->assertConflict()->assertJsonPath('code', 'slot_taken');

        Notification::assertNothingSent();
        $this->assertSame(0, PublicBookingRequest::query()->count());
    }

    public function test_confirming_with_the_link_makes_a_client_with_portal_access_and_a_request(): void
    {
        // The practice books without confirmation — the page still sends a request.
        $this->bookingPolicy($this->vega, ['requires_confirmation' => false]);
        $this->ask();
        $token = $this->tokenOf($this->emailed());

        // Opening the link shows what it is for, and uses nothing up.
        $this->portal('POST', 'booking-requests/preview', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('data.practice.name', 'Vega Practice')
            ->assertJsonPath('data.practice.slug', $this->practice->slug)
            ->assertJsonPath('data.service', 'Natal reading')
            ->assertJsonPath('data.starts_at', self::START)
            ->assertJsonPath('data.ends_at', '2026-10-20T09:30:00Z');

        $response = $this->portal('POST', 'booking-requests/confirm', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('data.state', 'ready')
            ->assertJsonPath('data.user.email', 'nina@example.com');

        $user = PortalUser::query()->sole();
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('Nina Novak', $user->name);
        $this->assertSame('Europe/Belgrade', $user->timezone);

        $client = Client::withoutGlobalScopes()->sole();
        $this->assertSame($this->practice->id, $client->workspace_id);
        $this->assertSame(['Nina', 'Novak', 'nina@example.com'], [$client->first_name, $client->last_name, $client->email]);
        $this->assertSame(ClientStatus::Lead, $client->status);
        $this->assertSame($this->vega->id, $client->assigned_user_id);

        $access = PortalAccess::query()->acrossPractices()->sole();
        $this->assertSame([$client->id, $user->id, PortalAccessStatus::Active], [$access->client_id, $access->portal_user_id, $access->status]);
        $this->assertNull($access->invited_by);

        $appointment = Appointment::withoutGlobalScopes()->findOrFail($response->json('appointment_id'));
        $this->assertSame(AppointmentStatus::Requested, $appointment->status);
        $this->assertSame(BookingSource::Public, $appointment->booking_source);
        $this->assertSame(LocationType::InPerson, $appointment->location_type);
        $this->assertSame('First time — I would like to talk about work.', $appointment->client_note);
        $this->assertSame([$client->id, $this->vega->id, $user->id], [$appointment->client_id, $appointment->assigned_user_id, $appointment->portal_user_id]);
        $this->assertSame(self::START, $appointment->starts_at->toIso8601ZuluString());
        Event::assertDispatched(AppointmentBooked::class);

        $this->assertSame(['status' => 'requested', 'source' => 'public'], AuditLog::query()->where('event', AuditEvent::PortalAppointmentBooked)->sole()->properties);
        $this->assertSame(['new_client' => true], AuditLog::query()->where('event', AuditEvent::PublicBookingConfirmed)->sole()->properties);
        $this->assertNotNull(PublicBookingRequest::query()->sole()->used_at);

        // Signed in, with the practice open: the request is in their portal.
        $this->portal('GET', 'appointments?when=upcoming')
            ->assertJsonPath('data.0.id', $appointment->id)
            ->assertJsonPath('data.0.status', 'requested')
            ->assertJsonPath('data.0.booked_in_portal', true);

        // The link works once.
        $this->portal('POST', 'booking-requests/confirm', ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->portal('POST', 'booking-requests/preview', ['token' => $token])->assertUnprocessable();
        $this->assertSame(1, Appointment::withoutGlobalScopes()->count());
    }

    public function test_the_code_works_on_another_device_and_five_wrong_ones_end_it(): void
    {
        $this->ask();
        $code = $this->codeOf($this->emailed());
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->portal('POST', 'booking-requests/confirm', ['email' => 'nina@example.com', 'code' => $wrong])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
        $this->assertSame(1, PublicBookingRequest::query()->sole()->attempts);

        $this->portal('POST', 'booking-requests/confirm', ['email' => 'NINA@example.com', 'code' => substr($code, 0, 3).' '.substr($code, 3)])
            ->assertOk()
            ->assertJsonPath('data.state', 'ready');
        $this->assertSame(1, Appointment::withoutGlobalScopes()->count());

        // A new request; five wrong codes end it, the right one no longer works then.
        $this->forgetPortalCookie();
        Notification::fake();
        $this->ask(['email' => 'mila@example.com', 'starts_at' => '2026-10-20T10:00:00Z']);
        $code = $this->codeOf($this->emailed());
        $wrong = $code === '000000' ? '111111' : '000000';

        foreach (range(1, 5) as $ignored) {
            $this->portal('POST', 'booking-requests/confirm', ['email' => 'mila@example.com', 'code' => $wrong])->assertUnprocessable();
        }

        $this->portal('POST', 'booking-requests/confirm', ['email' => 'mila@example.com', 'code' => $code])->assertUnprocessable();
        $this->assertSame(1, Appointment::withoutGlobalScopes()->count());
    }

    public function test_an_existing_portal_client_keeps_their_record(): void
    {
        $ana = Client::factory()->inWorkspace($this->practice->id)->create(['email' => 'ana@example.com', 'first_name' => 'Ana']);
        $account = $this->portalUserFor($ana);

        $this->ask(['email' => 'ana@example.com', 'first_name' => 'Anna']);
        $this->portal('POST', 'booking-requests/confirm', ['token' => $this->tokenOf($this->emailed())])->assertOk();

        $this->assertSame(1, Client::withoutGlobalScopes()->count());
        $this->assertSame('Ana', $ana->fresh()->first_name);
        $appointment = Appointment::withoutGlobalScopes()->sole();
        $this->assertSame([$ana->id, $account->id], [$appointment->client_id, $appointment->portal_user_id]);
        $this->assertEmpty(AuditLog::query()->where('event', AuditEvent::PublicBookingConfirmed)->sole()->properties);
    }

    public function test_a_client_record_without_portal_access_is_not_taken_over(): void
    {
        $boris = Client::factory()->inWorkspace($this->practice->id)->create(['email' => 'boris@example.com']);

        $this->ask(['email' => 'boris@example.com', 'first_name' => 'Boris']);
        $this->portal('POST', 'booking-requests/confirm', ['token' => $this->tokenOf($this->emailed())])->assertOk();

        // The practice decides who sees a record in the portal: the person gets one of their own.
        $this->assertSame(2, Client::withoutGlobalScopes()->count());
        $this->assertSame(0, PortalAccess::query()->acrossPractices()->where('client_id', $boris->id)->count());
        $this->assertNotSame($boris->id, Appointment::withoutGlobalScopes()->sole()->client_id);
    }

    public function test_a_time_taken_meanwhile_is_a_409_and_the_link_still_picks_another(): void
    {
        $this->ask();
        $token = $this->tokenOf($this->emailed());

        $taken = Client::factory()->inWorkspace($this->practice->id)->create();
        Appointment::factory()->forClient($taken, $this->vega)->at('2026-10-20 08:30', 60)->create();

        $free = $this->starts($this->portal('POST', 'booking-requests/confirm', ['token' => $token])
            ->assertConflict()
            ->assertJsonPath('code', 'slot_taken'), 'slots');
        $this->assertNotEmpty($free);
        $this->assertNotContains(self::START, $free);

        // Nothing was made, and the link still works.
        $this->assertSame(0, PortalUser::query()->count());
        $this->assertSame(1, Client::withoutGlobalScopes()->count());
        $this->assertNull(PublicBookingRequest::query()->sole()->used_at);

        $this->portal('POST', 'booking-requests/confirm', ['token' => $token, 'starts_at' => $free[0]])->assertOk();
        $this->assertSame($free[0], Appointment::withoutGlobalScopes()->where('booking_source', 'public')->sole()->starts_at->toIso8601ZuluString());
    }

    public function test_the_page_closing_meanwhile_stops_the_confirmation(): void
    {
        $this->ask();
        $token = $this->tokenOf($this->emailed());

        $this->bookingPolicy($this->vega, ['public_page' => false]);

        $this->portal('POST', 'booking-requests/preview', ['token' => $token])->assertUnprocessable();
        $this->portal('POST', 'booking-requests/confirm', ['token' => $token])->assertForbidden()->assertJsonPath('code', 'booking_disabled');
        $this->assertSame(0, Appointment::withoutGlobalScopes()->count());
    }

    public function test_the_link_expires_and_asking_again_replaces_it(): void
    {
        $this->ask();
        $first = $this->tokenOf($this->emailed());

        Notification::fake();
        $this->ask(['starts_at' => '2026-10-20T10:00:00Z']);
        $second = $this->tokenOf($this->emailed());

        $this->portal('POST', 'booking-requests/confirm', ['token' => $first])->assertUnprocessable();

        $this->travel(31)->minutes();
        $this->portal('POST', 'booking-requests/confirm', ['token' => $second])->assertUnprocessable();
        $this->assertSame(0, Appointment::withoutGlobalScopes()->count());
    }

    public function test_asking_is_limited_per_address(): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->ask()->assertAccepted();
        }

        $this->ask()->assertTooManyRequests();
        $this->ask(['email' => 'someone.else@example.com'])->assertAccepted();
    }

    public function test_the_owner_switches_the_page_on_and_gets_its_address(): void
    {
        $this->bookingPolicy($this->vega, ['public_page' => false]);

        $this->actingAs($this->vega)
            ->putJson('/api/v1/booking-policy', ['public_page' => true])
            ->assertOk()
            ->assertJsonPath('data.public_page', true)
            ->assertJsonPath('data.public_url', config('portal.url').'/book/'.$this->practice->slug);

        $this->page()->assertOk();
    }

    public function test_requests_are_pruned_a_day_later(): void
    {
        $this->ask();
        $this->travel(25)->hours();

        $this->artisan('data:prune')->assertSuccessful();

        $this->assertSame(0, PublicBookingRequest::query()->count());
    }
}
