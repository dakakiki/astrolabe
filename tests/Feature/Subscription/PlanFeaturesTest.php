<?php

namespace Tests\Feature\Subscription;

use App\Actions\Appointments\CancelAppointment;
use App\Astrology\Contracts\EphemerisEngine;
use App\Enums\Plan;
use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Models\PortalUser;
use App\Notifications\PortalInvite;
use App\Support\Notifications\ClientRecipient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Notifications\BooksInThePortal;
use Tests\TestCase;

/**
 * What the trial and each plan allow (docs/spec/07, "Raspored funkcija po paketima"):
 * the trial has branding only, Solo the chart snapshot only, Professional everything (chart PDFs too) —
 * also while a failed payment's grace or a cancelled period runs. Without Professional
 * the portal is paused, not revoked: no sign-in, booking or email to clients, and the
 * same link opens again with the plan.
 */
class PlanFeaturesTest extends TestCase
{
    use BooksInThePortal, RefreshDatabase;

    /** [portal, branding, chart_snapshot, chart_pdf] */
    private const STATES = [
        'trial' => [false, true, false, false],
        'solo' => [false, false, true, false],
        'professional' => [true, true, true, true],
        'professional, payment failed, in grace' => [true, true, true, true],
        'professional, cancelled, period running' => [true, true, true, true],
        'solo, cancelled, period running' => [false, false, true, false],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPractice();
        Notification::fake();
    }

    /** The practice in one state of its trial or plan, with the dates that keep it open. */
    private function inState(string $state): void
    {
        $attributes = match ($state) {
            'trial' => ['plan' => null, 'subscription_status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->addDays(10)],
            'solo' => ['plan' => Plan::Solo, 'subscription_status' => SubscriptionStatus::Active],
            'professional' => ['plan' => Plan::Professional, 'subscription_status' => SubscriptionStatus::Active],
            'professional, payment failed, in grace' => ['plan' => Plan::Professional, 'subscription_status' => SubscriptionStatus::PastDue, 'grace_ends_at' => now()->addDays(5)],
            'professional, cancelled, period running' => ['plan' => Plan::Professional, 'subscription_status' => SubscriptionStatus::Cancelled, 'current_period_ends_at' => now()->addDays(20)],
            'solo, cancelled, period running' => ['plan' => Plan::Solo, 'subscription_status' => SubscriptionStatus::Cancelled, 'current_period_ends_at' => now()->addDays(20)],
        };

        $this->practice->forceFill($attributes + [
            'trial_ends_at' => null,
            'grace_ends_at' => null,
            'current_period_ends_at' => null,
        ])->save();
    }

    /**
     * One request as production serves it (scoped instances such as the calculation meter
     * are not carried over from the previous request).
     *
     * @param  array<string, mixed>  $data
     */
    private function api(string $method, string $uri, array $data = []): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($this->astrologer)->json($method, '/api/v1/'.$uri, $data);
    }

    private function assertFeature(bool $allowed, TestResponse $response, string $feature, string $state): void
    {
        $this->assertSame($allowed ? 200 : 403, $response->status(), "{$state}: {$feature}");

        if (! $allowed) {
            $response->assertJsonPath('code', 'plan_feature_unavailable')
                ->assertJsonPath('feature', $feature)
                ->assertJsonPath('message', __("subscription.feature.{$feature}"));
        }
    }

    public function test_the_trial_and_each_plan_allow_their_features_and_refuse_the_others(): void
    {
        $vera = $this->api('POST', 'clients', [
            'first_name' => 'Vera',
            'email' => 'vera@example.com',
            'birth' => [
                'birth_date' => '1985-07-15', 'birth_time' => '14:30', 'time_accuracy' => 'exact',
                'birth_place' => 'Novi Sad', 'birth_country_code' => 'RS',
                'latitude' => 45.25167, 'longitude' => 19.83694, 'birth_timezone' => 'Europe/Belgrade',
            ],
        ])->assertCreated()->json('data.id');
        $consultation = $this->api('POST', 'consultations', [
            'client_id' => $vera,
            'status' => 'completed',
            'starts_at' => '2026-10-01T10:00',
        ])->assertCreated()->json('data.id');

        foreach (array_keys(self::STATES) as $i => $state) {
            [$portal, $branding, $snapshot, $pdf] = self::STATES[$state];
            $this->inState($state);
            $engineCalls = app(EphemerisEngine::class)->calls;
            // A colour of its own each time: branding sent back unchanged is not a change.
            $colour = sprintf('#33669%d', $i);

            // The SPA reads the same answers from /me.
            $this->api('GET', 'me')->assertJsonPath('data.workspace.subscription.features', [
                'portal' => $portal,
                'branding' => $branding,
                'chart_snapshot' => $snapshot,
                'chart_pdf' => $pdf,
            ]);

            // Inviting again only sends a new link while the first is unanswered.
            $this->assertFeature($portal, $this->api('POST', "clients/{$vera}/portal/invitation"), 'portal', $state);
            $this->assertFeature($branding, $this->api('PATCH', 'workspace', ['brand_color' => $colour]), 'branding', $state);
            $this->assertFeature($snapshot, $this->api('POST', "consultations/{$consultation}/chart"), 'chart_snapshot', $state);

            if (! $pdf) {
                // Refused before the engine, as the snapshot; allowed, it is a PDF (ChartPdfTest).
                $calls = app(EphemerisEngine::class)->calls;
                $this->assertFeature(false, $this->api('GET', "clients/{$vera}/chart/pdf"), 'chart_pdf', $state);
                $this->assertSame($calls, app(EphemerisEngine::class)->calls, $state);
            } else {
                $this->api('GET', "clients/{$vera}/chart/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
            }

            if (! $snapshot) {
                // Refused before the engine: the trial's calculations are not spent on it.
                $this->assertSame($engineCalls, app(EphemerisEngine::class)->calls, $state);
                $this->assertSame(0, (int) DB::table('workspace_calculation_days')->sum('calculations'), $state);
            }
        }
    }

    public function test_solo_cannot_change_its_branding_but_keeps_its_other_settings(): void
    {
        Storage::fake('attachments');
        $this->practice->forceFill(['brand_color' => '#aa33ff'])->save();
        $this->inState('solo');

        // A change of what clients see, clearing it included, and the logo.
        foreach ([['display_name' => 'Vega Studio'], ['display_name' => null], ['brand_color' => '#AA3300'], ['name' => 'Vega', 'brand_color' => null]] as $change) {
            $this->api('PATCH', 'workspace', $change)
                ->assertForbidden()
                ->assertJsonPath('code', 'plan_feature_unavailable')
                ->assertJsonPath('feature', 'branding');
        }
        $this->app->forgetScopedInstances();
        $this->actingAs($this->astrologer)
            ->post('/api/v1/workspace/logo', ['logo' => UploadedFile::fake()->image('logo.png', 300, 100)], ['Accept' => 'application/json'])
            ->assertForbidden()
            ->assertJsonPath('feature', 'branding');
        $this->api('DELETE', 'workspace/logo')->assertForbidden()->assertJsonPath('feature', 'branding');

        // Every other section saves through the same PATCH and still does.
        $this->api('PATCH', 'workspace', ['name' => 'Vega Studio'])->assertOk()->assertJsonPath('data.name', 'Vega Studio');
        $this->api('PATCH', 'workspace', ['timezone' => 'Europe/Paris', 'default_currency' => 'EUR'])
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Europe/Paris');
        // So does the Branding page sent back as it is (the colour in capitals is the same colour).
        $this->api('PATCH', 'workspace', ['display_name' => 'Vega Astrology', 'brand_color' => '#AA33FF'])->assertOk();

        $practice = $this->practice->fresh();
        $this->assertSame('Vega Studio', $practice->name);
        $this->assertSame('Europe/Paris', $practice->timezone);
        $this->assertSame('Vega Astrology', $practice->display_name);
        $this->assertSame('#aa33ff', $practice->brand_color);
        Storage::disk('attachments')->assertDirectoryEmpty('/');
    }

    public function test_the_portal_pauses_on_solo_and_in_the_trial_and_opens_again_on_professional(): void
    {
        $this->signInToPortal($this->portalUser);
        $this->portal('GET', 'home')->assertOk();

        foreach (['solo', 'trial', 'solo, cancelled, period running'] as $state) {
            $this->inState($state);

            $this->portal('GET', 'home')->assertForbidden()->assertJsonPath('code', 'portal_no_access');
            $this->portal('GET', 'booking')->assertForbidden()->assertJsonPath('code', 'portal_no_access');
            $this->assertNull(ClientRecipient::access($this->practice->id, $this->client->id), $state);

            // Paused, not revoked: the astrologer still sees the client's access.
            $this->api('GET', "clients/{$this->client->id}/portal")->assertOk()->assertJsonPath('data.status', 'active');
        }

        // Back on Professional the same link opens again, with no new invitation.
        $this->inState('professional');
        $this->portal('GET', 'home')->assertOk();
        $this->assertNotNull(ClientRecipient::access($this->practice->id, $this->client->id));
        Notification::assertSentTimes(PortalInvite::class, 0);
    }

    public function test_clients_get_no_email_or_reminder_while_the_portal_is_closed(): void
    {
        $appointment = $this->appointmentByThePractice('2026-10-05 13:00');
        $other = $this->appointmentByThePractice('2026-10-06 13:00');
        $this->inState('solo');

        // A day before: the reminder is due, but the client cannot be reached.
        $this->travelTo('2026-10-04 13:00:30');
        $this->artisan('notifications:send-client-reminders')->assertSuccessful();

        $this->inPractice(fn () => app(CancelAppointment::class)->handle($other, null));

        Notification::assertNothingSentTo($this->portalUser);
        $this->assertNotNull($appointment->fresh()->client_reminder_sent_at);
    }

    public function test_an_invitation_sent_on_professional_waits_while_the_portal_is_closed(): void
    {
        $mila = Client::factory()->inWorkspace($this->practice->id)->create(['first_name' => 'Mila', 'email' => 'mila@example.com']);
        $this->api('POST', "clients/{$mila->id}/portal/invitation")->assertOk();

        $token = null;
        Notification::assertSentOnDemand(PortalInvite::class, function (PortalInvite $mail, array $channels, AnonymousNotifiable $notifiable) use (&$token) {
            $url = $mail->toMail($notifiable)->actionUrl;
            $token = substr($url, strpos($url, '#') + 1);

            return $notifiable->routes['mail'] === 'mila@example.com';
        });

        $this->inState('solo');
        $this->portal('POST', 'invitations/preview', ['token' => $token])->assertJsonPath('data.status', 'unavailable');
        $this->portal('POST', 'invitations/accept', ['token' => $token])->assertUnprocessable();
        $this->assertNull(PortalUser::query()->where('email', 'mila@example.com')->first());

        $this->inState('professional');
        $this->portal('POST', 'invitations/accept', ['token' => $token])->assertOk();
    }
}
