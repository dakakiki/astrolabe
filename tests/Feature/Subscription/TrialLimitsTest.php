<?php

namespace Tests\Feature\Subscription;

use App\Astrology\Contracts\EphemerisEngine;
use App\Astrology\Engines\FakeEngine;
use App\Enums\ClientStatus;
use App\Enums\Plan;
use App\Enums\SubscriptionStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\RelatedPerson;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The trial's limits (docs/spec/07, "Trial"): five clients, archived ones included, and
 * thirty engine runs a day on the astrologer's calendar. A chart already calculated opens
 * at no cost, also at the limit; the dashboard's transit card never counts.
 */
class TrialLimitsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Workspace $practice;

    private FakeEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 2 December 2026, 11:00 in Belgrade.
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'UTC'));

        $this->user = User::factory()->onTrial()->create(['timezone' => 'Europe/Belgrade']);
        $this->practice = Workspace::query()->findOrFail($this->user->current_workspace_id);
        $this->engine = app(EphemerisEngine::class);
    }

    /**
     * One request as production serves it. The meter lives for one request (scoped);
     * the test application would otherwise carry it over from the previous one.
     *
     * @param  array<string, mixed>  $data
     */
    private function api(string $method, string $uri, array $data = [], ?User $as = null): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($as ?? $this->user)->json($method, '/api/v1/'.$uri, $data);
    }

    private function newClient(string $name, bool $withBirth = false): TestResponse
    {
        return $this->api('POST', 'clients', array_filter([
            'first_name' => $name,
            'birth' => $withBirth ? [
                'birth_date' => '1985-07-15',
                'birth_time' => '14:30',
                'time_accuracy' => 'exact',
                'birth_place' => 'Novi Sad',
                'birth_country_code' => 'RS',
                'latitude' => 45.25167,
                'longitude' => 19.83694,
                'birth_timezone' => 'Europe/Belgrade',
            ] : null,
        ]));
    }

    private function clientsInPractice(): int
    {
        return Client::withoutGlobalScopes()->where('workspace_id', $this->practice->id)->count();
    }

    /** Engine runs counted for the practice on a day of the astrologer's calendar. */
    private function calculations(string $day = '2026-12-02'): int
    {
        return (int) DB::table('workspace_calculation_days')
            ->where('workspace_id', $this->practice->id)
            ->where('day', $day)
            ->value('calculations');
    }

    private function countedSoFar(int $calculations, string $day = '2026-12-02'): void
    {
        DB::table('workspace_calculation_days')->updateOrInsert(
            ['workspace_id' => $this->practice->id, 'day' => $day],
            ['calculations' => $calculations],
        );
    }

    public function test_the_trial_holds_five_clients_archived_ones_included(): void
    {
        Client::factory()->inWorkspace($this->practice->id)->count(3)->create();
        Client::factory()->inWorkspace($this->practice->id)->create(['status' => ClientStatus::Archived]);

        $fifth = $this->newClient('Eva')->assertCreated()->json('data.id');

        $this->newClient('Mila')
            ->assertForbidden()
            ->assertJsonPath('code', 'trial_client_limit')
            ->assertJsonPath('limit', 5)
            ->assertJsonPath('message', __('subscription.client_limit', ['limit' => 5]));
        $this->assertSame(5, $this->clientsInPractice());

        // The five themselves stay as editable as ever.
        $this->api('PATCH', "clients/{$fifth}", ['first_name' => 'Eve'])->assertOk();
    }

    public function test_deleting_a_client_frees_a_place_and_a_plan_has_no_limit(): void
    {
        $clients = Client::factory()->inWorkspace($this->practice->id)->count(5)->create();
        $this->newClient('Eva')->assertForbidden();

        $this->api('DELETE', "clients/{$clients[0]->id}", ['confirmation' => $clients[0]->fullName()])->assertNoContent();
        $this->newClient('Eva')->assertCreated();

        $this->practice->forceFill(['plan' => Plan::Solo, 'subscription_status' => SubscriptionStatus::Active, 'trial_ends_at' => null])->save();
        $this->newClient('Mila')->assertCreated();
        $this->assertSame(6, $this->clientsInPractice());
    }

    public function test_making_a_related_person_a_client_counts_as_a_new_client(): void
    {
        $clients = Client::factory()->inWorkspace($this->practice->id)->count(5)->create();
        $person = RelatedPerson::factory()->relatedTo($clients[0])->create();

        $this->api('POST', "related-people/{$person->id}/convert")
            ->assertForbidden()
            ->assertJsonPath('code', 'trial_client_limit');

        $person = RelatedPerson::withoutGlobalScopes()->findOrFail($person->id);
        $this->assertNull($person->deleted_at);
        $this->assertNull($person->converted_client_id);
        $this->assertSame(5, $this->clientsInPractice());
    }

    public function test_each_engine_run_counts_once_per_request_and_an_opened_chart_not_at_all(): void
    {
        $ana = $this->newClient('Ana', withBirth: true)->json('data.id');
        $vera = $this->newClient('Vera', withBirth: true)->json('data.id');

        $this->api('GET', "clients/{$ana}/chart")->assertOk()->assertJsonPath('data.status', 'ready');
        $this->assertSame(1, $this->calculations());

        // Opened again: from the cache — no engine, nothing counted.
        $this->api('GET', "clients/{$ana}/chart")->assertOk();
        $this->assertSame(1, $this->engine->calls);
        $this->assertSame(1, $this->calculations());

        // Another house system is a new calculation.
        $this->api('GET', "clients/{$ana}/chart?house_system=koch")->assertOk();
        $this->assertSame(2, $this->calculations());

        // Vera's chart and her transits in one request: two engine runs, one calculation.
        $this->api('GET', "clients/{$vera}/transits")->assertOk()->assertJsonPath('data.status', 'ready');
        $this->assertSame(4, $this->engine->calls);
        $this->assertSame(3, $this->calculations());

        // Synastry compares two charts already calculated: no engine, nothing counted.
        $this->api('GET', "clients/{$ana}/synastry?with_client={$vera}")->assertOk();
        $this->assertSame(4, $this->engine->calls);
        $this->assertSame(3, $this->calculations());

        // The sky calendar: two series, one calculation.
        $this->api('GET', 'sky')->assertOk();
        $this->assertSame(6, $this->engine->calls);
        $this->assertSame(4, $this->calculations());
    }

    public function test_the_thirtieth_run_passes_then_new_runs_are_refused_and_opened_charts_still_open(): void
    {
        $ana = $this->newClient('Ana', withBirth: true)->json('data.id');
        $this->api('GET', "clients/{$ana}/chart")->assertOk();
        $this->countedSoFar(29);

        $this->api('GET', 'sky')->assertOk();
        $this->assertSame(30, $this->calculations());
        $calls = $this->engine->calls;

        foreach (["clients/{$ana}/chart?house_system=koch", "clients/{$ana}/transits", 'sky'] as $uri) {
            $this->api('GET', $uri)
                ->assertForbidden()
                ->assertJsonPath('code', 'trial_calculation_limit')
                ->assertJsonPath('limit', 30)
                ->assertJsonPath('message', __('subscription.calculation_limit', ['limit' => 30]));
        }

        // The chart already calculated still opens.
        $this->api('GET', "clients/{$ana}/chart")->assertOk()->assertJsonPath('data.status', 'ready');

        $this->assertSame($calls, $this->engine->calls);
        $this->assertSame(30, $this->calculations());
    }

    public function test_the_dashboards_transit_card_neither_counts_nor_is_refused(): void
    {
        $vera = Client::withoutGlobalScopes()->findOrFail($this->newClient('Vera', withBirth: true)->json('data.id'));
        Appointment::factory()->forClient($vera, $this->user)->at('2026-12-03 09:00')->create();

        // Her chart and the sky: two engine runs, neither counted.
        $this->api('GET', 'dashboard')->assertOk()->assertJsonPath('data.transits.moment', '2026-12-02T10:00:00Z');
        $this->assertSame(2, $this->engine->calls);
        $this->assertSame(0, $this->calculations());

        // With the day used up the card is still drawn.
        $this->countedSoFar(30);
        $this->api('GET', 'dashboard')->assertOk()->assertJsonPath('data.transits.moment', '2026-12-02T10:00:00Z');
        $this->assertSame(3, $this->engine->calls);
        $this->assertSame(30, $this->calculations());
    }

    public function test_the_count_starts_again_at_midnight_on_the_astrologers_clock(): void
    {
        // 23:30 in Belgrade.
        $this->travelTo(CarbonImmutable::parse('2026-12-02 22:30:00', 'UTC'));
        $this->countedSoFar(30);

        $this->api('GET', 'sky')->assertForbidden()->assertJsonPath('code', 'trial_calculation_limit');

        // Half a minute past midnight in Belgrade, still 2 December in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-02 23:00:30', 'UTC'));
        $this->api('GET', 'sky')->assertOk();

        $this->assertSame(30, $this->calculations('2026-12-02'));
        $this->assertSame(1, $this->calculations('2026-12-03'));
    }

    public function test_a_paid_practice_has_neither_limit(): void
    {
        $paid = User::factory()->withWorkspace()->create();
        Client::factory()->inWorkspace($paid->current_workspace_id)->count(5)->create();

        $this->api('POST', 'clients', ['first_name' => 'Eva'], $paid)->assertCreated();
        $this->api('GET', 'sky', as: $paid)->assertOk();

        $this->assertSame(0, DB::table('workspace_calculation_days')->count());
    }
}
