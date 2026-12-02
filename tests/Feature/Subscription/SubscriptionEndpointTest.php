<?php

namespace Tests\Feature\Subscription;

use App\Enums\ClientStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\AddsWorkspaceMembers;
use Tests\TestCase;

/**
 * `GET /subscription` (docs/spec/07, "Settings → Billing"): the trial or plan, what the
 * trial has used today, the plans and prices; any member reads it, the owner manages it.
 */
class SubscriptionEndpointTest extends TestCase
{
    use AddsWorkspaceMembers, RefreshDatabase;

    public function test_the_owner_sees_the_trial_its_usage_and_the_plans(): void
    {
        $this->travelTo('2026-12-02 22:30:00');
        // Already 3 December in Tokyo: the day the calculations are counted on.
        $owner = User::factory()->onTrial()->create(['timezone' => 'Asia/Tokyo']);
        $workspace = $owner->currentWorkspace;
        Client::factory()->count(2)->inWorkspace($workspace->id)->create();
        Client::factory()->inWorkspace($workspace->id)->create(['status' => ClientStatus::Archived]);
        Client::factory()->inWorkspace($workspace->id)->create()->delete();
        DB::table('workspace_calculation_days')->insert([
            ['workspace_id' => $workspace->id, 'day' => '2026-12-03', 'calculations' => 12],
            ['workspace_id' => $workspace->id, 'day' => '2026-12-02', 'calculations' => 30],
        ]);

        $this->actingAs($owner)->getJson('/api/v1/subscription')
            ->assertOk()
            ->assertJsonPath('data.subscription.status', 'trialing')
            ->assertJsonPath('data.subscription.trial_days_left', 14)
            ->assertJsonPath('data.subscription.limits', ['clients' => 5, 'calculations' => 30])
            // Archived clients count against the limit; deleted ones do not.
            ->assertJsonPath('data.usage', ['clients' => 3, 'calculations_today' => 12, 'portal_clients' => 0])
            ->assertJsonPath('data.plans', [
                ['key' => 'solo', 'prices' => ['monthly' => 19, 'annual' => 190]],
                ['key' => 'professional', 'prices' => ['monthly' => 29, 'annual' => 290]],
            ])
            ->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('data.can_manage', true);
    }

    public function test_a_member_reads_it_but_does_not_manage_it(): void
    {
        $owner = User::factory()->withWorkspace()->create();

        $this->actingAs($this->memberOf($owner))->getJson('/api/v1/subscription')
            ->assertOk()
            ->assertJsonPath('data.subscription.status', 'active')
            ->assertJsonPath('data.subscription.plan', 'professional')
            ->assertJsonPath('data.subscription.limits', ['clients' => null, 'calculations' => null])
            ->assertJsonPath('data.can_manage', false);
    }

    public function test_a_read_only_practice_still_reads_it(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->onTrial()->create();
        $owner->currentWorkspace->forceFill([
            'subscription_status' => SubscriptionStatus::Expired,
            'expired_at' => CarbonImmutable::now()->subDays(10),
        ])->save();

        $this->actingAs($owner)->getJson('/api/v1/subscription')
            ->assertOk()
            ->assertJsonPath('data.subscription.read_only', true)
            ->assertJsonPath('data.subscription.deletion_on', CarbonImmutable::now()->addDays(80)->toIso8601ZuluString())
            ->assertJsonPath('data.usage.clients', 0);
    }

    /** B2: a closing practice is kept by paying, so its plan page stays open. */
    public function test_it_needs_a_signed_in_member_and_stays_open_while_the_practice_closes(): void
    {
        Notification::fake();
        $this->getJson('/api/v1/subscription')->assertUnauthorized();

        $owner = User::factory()->onTrial()->create();
        $this->actingAs($owner)->postJson('/api/v1/workspace/deletion', ['password' => 'password'])->assertOk();

        $this->actingAs($owner)->getJson('/api/v1/subscription')
            ->assertOk()
            ->assertJsonPath('data.subscription.status', 'trialing')
            ->assertJsonPath('data.freemius', ['linked' => false, 'sandbox' => false])
            ->assertJsonPath('data.billing_cycle', null)
            ->assertJsonPath('data.payments', []);
    }
}
