<?php

namespace Tests\Feature\Freemius;

use App\Enums\AuditEvent;
use App\Enums\Plan;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\FreemiusPurchase;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\PracticeDeletionCancelled;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\AddsWorkspaceMembers;
use Tests\TestCase;

/**
 * A license becomes a practice's plan (docs/spec/07, "Tok kupovine"): bought in the app
 * (the buyer's address must be the owner's), claimed from the website's signed redirect,
 * or waiting for the owner to confirm the address it was bought with. One license, one
 * practice; one running license per practice. All of it works while the practice is
 * read-only or the sweep has scheduled it for deletion.
 */
class PurchaseTest extends TestCase
{
    use AddsWorkspaceMembers, FreemiusFixtures, RefreshDatabase;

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

    private function purchase(int $licenseId, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)->postJson('/api/v1/subscription/purchases', ['license_id' => $licenseId]);
    }

    private function claim(string $url, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)->postJson('/api/v1/subscription/claims', ['url' => $url]);
    }

    public function test_the_owners_own_checkout_purchase_becomes_the_plan(): void
    {
        $this->fsLicense(55, 'VERA@example.com');

        $this->purchase(55)
            ->assertOk()
            ->assertJsonPath('data.subscription.status', 'active')
            ->assertJsonPath('data.subscription.plan', 'professional')
            ->assertJsonPath('data.billing_cycle', 'monthly')
            ->assertJsonPath('data.freemius.linked', true)
            ->assertJsonPath('data.can_manage', true);

        $practice = $this->practice->refresh();
        $this->assertSame(55, $practice->freemius_license_id);
        $this->assertSame(9055, $practice->freemius_user_id);
        $this->assertSame($practice->getKey(), FreemiusPurchase::query()->sole()->workspace_id);

        $entry = AuditLog::query()->where('event', AuditEvent::SubscriptionChanged)->sole();
        $this->assertSame('checkout', $entry->properties['via']);
        $this->assertSame($this->owner->getKey(), $entry->user_id);
    }

    public function test_a_purchase_with_another_address_is_not_taken_from_the_checkout(): void
    {
        $this->fsLicense(55, 'someone@example.com');

        $this->purchase(55)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'purchase_email_mismatch')
            ->assertJsonPath('message', __('subscription.freemius.purchase_email_mismatch'));

        $this->assertNull($this->practice->refresh()->freemius_license_id);
        $this->assertSame(SubscriptionStatus::Trialing, $this->practice->subscription_status);
    }

    public function test_a_license_freemius_does_not_know_or_of_the_sandbox_is_not_found(): void
    {
        $this->purchase(404)->assertUnprocessable()->assertJsonPath('code', 'purchase_not_found');

        $this->fsLicense(56, 'vera@example.com', ['environment' => 1]);
        $this->purchase(56)->assertUnprocessable()->assertJsonPath('code', 'purchase_not_found');

        $this->assertSame(0, FreemiusPurchase::query()->count());
    }

    public function test_a_license_of_another_practice_or_a_second_running_one_is_refused(): void
    {
        $other = User::factory()->onTrial()->create(['email' => 'mila@example.com']);
        $this->fsLicense(55, 'vera@example.com');
        $this->purchase(55)->assertOk();

        // The same license claimed by another practice.
        $this->claim($this->redirectUrl(55), $other)
            ->assertConflict()
            ->assertJsonPath('code', 'purchase_linked_elsewhere');
        $this->assertNull($this->practiceOf($other)->freemius_license_id);

        // A second license while the first still runs: plan changes go through the portal.
        $this->fsLicense(57, 'vera@example.com', ['user_id' => 9055]);
        $this->purchase(57)
            ->assertConflict()
            ->assertJsonPath('code', 'subscription_active');
        $this->assertSame(55, $this->practice->refresh()->freemius_license_id);
    }

    public function test_taking_a_license_the_practice_already_has_answers_with_the_plan(): void
    {
        // The webhook got there first.
        $this->fsLicense(55, 'vera@example.com');
        $this->webhook($this->event('license.created', 55))->assertOk();
        $this->assertSame(55, $this->practice->refresh()->freemius_license_id);

        $this->purchase(55)->assertOk()->assertJsonPath('data.subscription.status', 'active');
        $this->claim($this->redirectUrl(55))->assertOk()->assertJsonPath('data.freemius.linked', true);

        $this->assertSame($this->practice->getKey(), FreemiusPurchase::query()->sole()->workspace_id);
        $this->assertSame(1, AuditLog::query()->where('event', AuditEvent::SubscriptionChanged)->count());
    }

    public function test_only_the_owner_buys(): void
    {
        $member = $this->memberOf($this->owner);
        $this->fsLicense(55, $member->email);

        $this->purchase(55, $member)->assertForbidden();
        $this->claim($this->redirectUrl(55), $member)->assertForbidden();
        $this->actingAs($member)->postJson('/api/v1/subscription/sync')->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_a_website_purchase_with_another_address_is_claimed_with_its_signed_link(): void
    {
        $this->fsLicense(55, 'work@example.com', ['plan_id' => self::SOLO]);

        $this->claim($this->redirectUrl(55, 'work@example.com'))
            ->assertOk()
            ->assertJsonPath('data.subscription.plan', 'solo')
            ->assertJsonPath('data.subscription.status', 'active');

        $this->assertSame(55, $this->practice->refresh()->freemius_license_id);
        $this->assertSame('claim', AuditLog::query()->where('event', AuditEvent::SubscriptionChanged)->sole()->properties['via']);
    }

    public function test_a_link_without_a_valid_signature_proves_nothing(): void
    {
        $this->fsLicense(55);
        $url = $this->redirectUrl(55);

        $this->claim($this->redirectUrl(55, secret: 'sk_someone_else'))->assertUnprocessable()->assertJsonPath('code', 'invalid_signature');
        $this->claim(str_replace('license_id=55', 'license_id=56', $url))->assertUnprocessable()->assertJsonPath('code', 'invalid_signature');
        $this->claim(substr($url, 0, strpos($url, '&signature=')))->assertUnprocessable()->assertJsonPath('code', 'invalid_signature');
        $this->claim($url.'x')->assertUnprocessable()->assertJsonPath('code', 'invalid_signature');
        $this->claim('')->assertUnprocessable()->assertJsonValidationErrors('url');

        Http::assertNothingSent();
        $this->assertNull($this->practice->refresh()->freemius_license_id);
    }

    public function test_a_signature_that_comes_first_and_a_fragment_are_understood(): void
    {
        $this->fsLicense(55);
        $base = 'https://app.astrolabe.test/billing/claim';
        $query = 'license_id=55&email=buyer%40example.com&expiration=2027-01-02+10%3A00%3A00';
        $signature = hash_hmac('sha256', "{$base}?{$query}", self::SECRET);

        $this->claim("{$base}?signature={$signature}&{$query}#top")->assertOk();

        $this->assertSame(55, $this->practice->refresh()->freemius_license_id);
    }

    public function test_spaces_are_hashed_as_plus_signs_like_the_official_sdk(): void
    {
        $this->fsLicense(55);
        $signed = 'https://app.astrolabe.test/billing/claim?license_id=55&expiration=2027-01-02+10:00:00';
        $signature = hash_hmac('sha256', $signed, self::SECRET);

        $this->claim(str_replace('+', '%20', $signed).'&signature='.$signature)->assertOk();
    }

    public function test_a_purchase_made_before_registering_becomes_the_plan_when_the_address_is_confirmed(): void
    {
        $newcomer = User::factory()->unverified()->onTrial()->create(['email' => 'buyer@example.com']);
        $trialEnds = $this->practiceOf($newcomer)->trial_ends_at;
        $this->fsLicense(55, 'buyer@example.com');
        $this->webhook($this->event('license.created', 55))->assertOk();
        $this->assertNull(FreemiusPurchase::query()->sole()->workspace_id);

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $newcomer->id, 'hash' => sha1($newcomer->email)]);
        $this->actingAs($newcomer)->getJson($link)->assertNoContent();

        $practice = $this->practiceOf($newcomer);
        $this->assertSame(55, $practice->freemius_license_id);
        $this->assertSame(SubscriptionStatus::Active, $practice->subscription_status);
        $this->assertSame(Plan::Professional, $practice->plan);
        $this->assertFalse($practice->subscription()->isTrial());
        $this->assertEquals($trialEnds, $practice->trial_ends_at);
        $this->assertSame('registration', AuditLog::query()->where('event', AuditEvent::SubscriptionChanged)->sole()->properties['via']);
    }

    public function test_confirming_an_address_nobody_bought_with_asks_freemius_nothing(): void
    {
        $newcomer = User::factory()->unverified()->onTrial()->create(['email' => 'new@example.com']);

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $newcomer->id, 'hash' => sha1($newcomer->email)]);
        $this->actingAs($newcomer)->getJson($link)->assertNoContent();

        Http::assertNothingSent();
        $this->assertTrue($this->practiceOf($newcomer)->subscription()->isTrial());
    }

    public function test_a_read_only_practice_can_still_buy_claim_refresh_and_open_billing(): void
    {
        $this->practice->forceFill([
            'trial_ends_at' => CarbonImmutable::now()->subDays(3),
            'subscription_status' => SubscriptionStatus::Expired,
            'expired_at' => CarbonImmutable::now()->subDays(3),
        ])->save();
        $this->fsLicense(55, 'vera@example.com');
        $this->assertTrue($this->practice->subscription()->isReadOnly());

        $this->actingAs($this->owner)->getJson('/api/v1/subscription/checkout?plan=solo&cycle=annual')->assertOk();
        $this->purchase(55)->assertOk()->assertJsonPath('data.subscription.read_only', false);
        $this->claim($this->redirectUrl(55))->assertOk();
        $this->actingAs($this->owner)->postJson('/api/v1/subscription/sync')->assertOk();
        $this->actingAs($this->owner)->postJson('/api/v1/subscription/portal', ['section' => 'profile'])->assertOk();
    }

    public function test_a_plan_keeps_a_practice_the_sweep_scheduled_for_deletion(): void
    {
        $this->practice->forceFill([
            'trial_ends_at' => CarbonImmutable::now()->subDays(121),
            'subscription_status' => SubscriptionStatus::Expired,
            'expired_at' => CarbonImmutable::now()->subDays(91),
            'deletion_requested_at' => CarbonImmutable::now()->subDay(),
            'deletes_at' => CarbonImmutable::now()->addDays(29),
        ])->save();

        $this->actingAs($this->owner)->getJson('/api/v1/me')
            ->assertJsonPath('data.workspace.deletion.by_system', true);
        // The closed practice's other routes stay closed.
        $this->actingAs($this->owner)->getJson('/api/v1/clients')->assertForbidden();

        $this->fsLicense(55, 'vera@example.com');
        $this->purchase(55)->assertOk()->assertJsonPath('data.subscription.status', 'active');

        $this->assertNull($this->practice->refresh()->deletes_at);
        Notification::assertSentTo($this->owner, PracticeDeletionCancelled::class);
        $this->actingAs($this->owner)->getJson('/api/v1/me')->assertJsonPath('data.workspace.deletion', null);
        $this->actingAs($this->owner)->getJson('/api/v1/clients')->assertOk();
    }

    public function test_the_owners_own_deletion_is_not_by_the_system(): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/workspace/deletion', ['password' => 'password'])->assertOk();

        $this->actingAs($this->owner)->getJson('/api/v1/me')
            ->assertJsonPath('data.workspace.deletion.by_system', false);
    }
}
