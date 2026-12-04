<?php

namespace Tests\Feature\Admin;

use App\Enums\AuditEvent;
use App\Enums\ExportStatus;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkspaceExport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin → Deletions & exports: practices scheduled for deletion, read-only practices and
 * when the sweep schedules theirs, and the exports still kept — names, dates and states.
 */
class AdminDataRequestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_operator_sees_scheduled_deletions_read_only_practices_and_exports(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00'));
        $admin = User::factory()->admin()->create();

        $leaving = User::factory()->withWorkspace(['name' => 'Leaving Practice'])->create(['name' => 'Mila Leaving', 'email' => 'mila@example.com']);
        $leaving->currentWorkspace->forceFill([
            'deletion_requested_at' => now()->subDays(2),
            'deletion_requested_by' => $leaving->id,
            'deletes_at' => now()->addDays(28),
        ])->save();

        $swept = User::factory()->withWorkspace(['name' => 'Swept Practice'])->create();
        $swept->currentWorkspace->forceFill([
            'subscription_status' => SubscriptionStatus::Expired,
            'expired_at' => now()->subDays(95),
            'deletion_requested_at' => now()->subDays(5),
            'deletes_at' => now()->addDays(25),
        ])->save();

        $readOnly = User::factory()->withWorkspace(['name' => 'Quiet Practice'])->create(['email' => 'quiet@example.com']);
        $readOnly->currentWorkspace->forceFill([
            'subscription_status' => SubscriptionStatus::Expired,
            'expired_at' => now()->subDays(10),
        ])->save();

        $active = User::factory()->withWorkspace(['name' => 'Busy Practice'])->create();
        WorkspaceExport::query()->forceCreate([
            'workspace_id' => $active->current_workspace_id,
            'requested_by' => $active->id,
            'status' => ExportStatus::Ready,
            'disk' => 'exports',
            'path' => 'x.zip',
            'file_size' => 2048,
            'completed_at' => now()->subHour(),
            'expires_at' => now()->addDays(6),
        ]);
        WorkspaceExport::query()->forceCreate([
            'workspace_id' => $leaving->current_workspace_id,
            'requested_by' => $leaving->id,
            'status' => ExportStatus::Pending,
            'created_at' => now()->subHours(2),
        ]);

        $response = $this->actingAs($admin)->getJson('/api/v1/admin/data-requests')->assertOk();

        $response->assertJsonCount(2, 'data.deletions')
            ->assertJsonPath('data.deletions.0.practice.name', 'Swept Practice')
            ->assertJsonPath('data.deletions.0.by_system', true)
            ->assertJsonPath('data.deletions.0.requested_by', null)
            ->assertJsonPath('data.deletions.1.practice.name', 'Leaving Practice')
            ->assertJsonPath('data.deletions.1.by_system', false)
            ->assertJsonPath('data.deletions.1.requested_by.name', 'Mila Leaving')
            ->assertJsonPath('data.deletions.1.owner.email', 'mila@example.com')
            ->assertJsonPath('data.deletions.1.deletes_at', '2027-01-01T10:00:00Z');

        // Read-only and not yet scheduled: the sweep schedules it 90 days after it turned read-only.
        $response->assertJsonCount(1, 'data.read_only')
            ->assertJsonPath('data.read_only.0.practice.name', 'Quiet Practice')
            ->assertJsonPath('data.read_only.0.owner.email', 'quiet@example.com')
            ->assertJsonPath('data.read_only.0.status', 'expired')
            ->assertJsonPath('data.read_only.0.deletion_scheduled_on', '2027-02-22T10:00:00Z');

        $response->assertJsonCount(2, 'data.exports')
            ->assertJsonPath('data.exports.0.status', 'ready')
            ->assertJsonPath('data.exports.0.practice.name', 'Busy Practice')
            ->assertJsonPath('data.exports.0.file_size', 2048)
            ->assertJsonPath('data.exports.1.status', 'pending')
            ->assertJsonPath('data.exports.1.requested_by.email', 'mila@example.com');

        // Nothing of what is inside, nor where the file lies.
        $this->assertStringNotContainsString('x.zip', $response->getContent());

        $look = AuditLog::query()->where('event', AuditEvent::AdminViewed)->sole();
        $this->assertSame(['screen' => 'data_requests'], $look->properties);
    }

    public function test_only_the_admin_sees_deletions_and_exports(): void
    {
        $astrologer = User::factory()->withWorkspace()->create();

        $this->actingAs($astrologer)->getJson('/api/v1/admin/data-requests')->assertForbidden();
    }
}
