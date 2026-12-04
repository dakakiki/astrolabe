<?php

namespace Tests\Feature\Admin;

use App\Enums\AuditEvent;
use App\Enums\SubscriptionStatus;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin → Announcements: the operator's banner for every astrologer, shown for a time,
 * closed by each person for themselves.
 */
class AdminAnnouncementsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $astrologer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->astrologer = User::factory()->withWorkspace()->create();
    }

    public function test_the_operator_publishes_changes_and_removes_an_announcement(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/admin/announcements', [
            'message' => "  Maintenance on Sunday 7 December, 06:00–06:30 UTC.\n",
            'tone' => 'warning',
            'ends_at' => now()->addDays(3)->toIso8601ZuluString(),
        ])
            ->assertCreated()
            ->assertJsonPath('data.message', 'Maintenance on Sunday 7 December, 06:00–06:30 UTC.')
            ->assertJsonPath('data.tone', 'warning')
            ->assertJsonPath('data.state', 'showing')
            ->assertJsonPath('data.author.id', $this->admin->id);

        $announcement = Announcement::query()->sole();
        $this->assertTrue($announcement->starts_at->lessThanOrEqualTo(now()));

        $this->actingAs($this->admin)->putJson("/api/v1/admin/announcements/{$announcement->id}", [
            'message' => 'Maintenance moved to Monday.',
            'tone' => 'info',
            'starts_at' => now()->addDay()->toIso8601ZuluString(),
            'ends_at' => null,
        ])
            ->assertOk()
            ->assertJsonPath('data.state', 'scheduled')
            ->assertJsonPath('data.ends_at', null);

        $this->actingAs($this->admin)->getJson('/api/v1/admin/announcements')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.message', 'Maintenance moved to Monday.')
            ->assertJsonPath('meta.max_length', Announcement::MAX_LENGTH);

        $this->actingAs($this->admin)->deleteJson("/api/v1/admin/announcements/{$announcement->id}")->assertNoContent();
        $this->assertDatabaseCount('announcements', 0);

        // The log keeps which one, what happened and when it shows — never the words.
        $saved = AuditLog::query()->where('event', AuditEvent::AdminAnnouncementSaved)->orderBy('id')->get();
        $this->assertSame(['published', 'changed'], $saved->pluck('properties.action')->all());
        $this->assertSame('warning', $saved[0]->properties['tone']);
        $this->assertStringNotContainsString('Maintenance', json_encode($saved->pluck('properties')));
        $this->assertSame(['announcement' => $announcement->id], AuditLog::query()->where('event', AuditEvent::AdminAnnouncementRemoved)->sole()->properties);
        $this->assertTrue(AuditLog::query()->where('event', AuditEvent::AdminViewed)->get()->contains(fn (AuditLog $log) => $log->properties['screen'] === 'announcements'));
    }

    public function test_an_announcement_needs_words_a_tone_and_an_end_after_its_start(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/admin/announcements', [
            'message' => str_repeat('a', Announcement::MAX_LENGTH + 1),
            'tone' => 'shout',
        ])->assertJsonValidationErrors(['message', 'tone']);

        $this->actingAs($this->admin)->postJson('/api/v1/admin/announcements', [
            'message' => 'Backwards',
            'tone' => 'info',
            'starts_at' => now()->addDays(2)->toIso8601ZuluString(),
            'ends_at' => now()->addDay()->toIso8601ZuluString(),
        ])->assertJsonValidationErrors(['ends_at' => 'The end must come after the start.']);

        $this->actingAs($this->admin)->postJson('/api/v1/admin/announcements', [
            'message' => 'Already over',
            'tone' => 'info',
            'ends_at' => now()->subMinute()->toIso8601ZuluString(),
        ])->assertJsonValidationErrors(['ends_at' => 'The end must be in the future.']);

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_the_times_are_the_operators_wall_clock_in_their_zone(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00'));

        $this->actingAs($this->admin)->postJson('/api/v1/admin/announcements', [
            'message' => 'Maintenance',
            'tone' => 'warning',
            'starts_at' => '2026-12-07T07:00',
            'ends_at' => '2026-12-07T07:30',
            'timezone' => 'Europe/Belgrade',
        ])
            ->assertCreated()
            ->assertJsonPath('data.starts_at', '2026-12-07T06:00:00Z')
            ->assertJsonPath('data.ends_at', '2026-12-07T06:30:00Z')
            ->assertJsonPath('data.state', 'scheduled');
    }

    public function test_only_the_admin_manages_announcements(): void
    {
        $this->actingAs($this->astrologer)->getJson('/api/v1/admin/announcements')->assertForbidden();
        $this->actingAs($this->astrologer)->postJson('/api/v1/admin/announcements', ['message' => 'Hi', 'tone' => 'info'])->assertForbidden();
    }

    public function test_astrologers_see_what_shows_now_until_they_close_it(): void
    {
        $now = Announcement::query()->create(['message' => 'New: chart PDFs', 'tone' => 'info', 'starts_at' => now()->subHour()]);
        $warning = Announcement::query()->create(['message' => 'Maintenance tonight', 'tone' => 'warning', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHours(5)]);
        Announcement::query()->create(['message' => 'Later', 'tone' => 'info', 'starts_at' => now()->addDay()]);
        Announcement::query()->create(['message' => 'Over', 'tone' => 'info', 'starts_at' => now()->subDays(3), 'ends_at' => now()->subDay()]);

        $this->actingAs($this->astrologer)->getJson('/api/v1/announcements')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $warning->id)
            ->assertJsonPath('data.0.tone', 'warning')
            ->assertJsonPath('data.1.message', 'New: chart PDFs');

        $this->actingAs($this->astrologer)->postJson("/api/v1/announcements/{$warning->id}/dismissal")->assertNoContent();
        // Twice is the same as once.
        $this->actingAs($this->astrologer)->postJson("/api/v1/announcements/{$warning->id}/dismissal")->assertNoContent();

        $this->actingAs($this->astrologer)->getJson('/api/v1/announcements')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $now->id);

        // Closed for this person only.
        $colleague = User::factory()->withWorkspace()->create();
        $this->actingAs($colleague)->getJson('/api/v1/announcements')->assertJsonCount(2, 'data');

        $this->actingAs($this->admin)->getJson('/api/v1/admin/announcements')
            ->assertJsonPath('data.1.id', $warning->id)
            ->assertJsonPath('data.1.dismissed', 1);

        // It ends on its own.
        $this->travelTo(CarbonImmutable::now()->addHours(6));
        $this->actingAs($colleague)->getJson('/api/v1/announcements')->assertJsonCount(1, 'data');
    }

    public function test_a_read_only_or_closing_practice_still_sees_and_closes_announcements(): void
    {
        $announcement = Announcement::query()->create(['message' => 'Hello', 'tone' => 'info', 'starts_at' => now()->subMinute()]);
        $practice = $this->astrologer->currentWorkspace;

        $practice->forceFill(['subscription_status' => SubscriptionStatus::Expired, 'expired_at' => now()->subDay()])->save();
        $this->actingAs($this->astrologer)->getJson('/api/v1/announcements')->assertJsonCount(1, 'data');

        $practice->forceFill(['deletion_requested_at' => now(), 'deletes_at' => now()->addDays(30)])->save();
        $this->actingAs($this->astrologer)->postJson("/api/v1/announcements/{$announcement->id}/dismissal")->assertNoContent();
        $this->actingAs($this->astrologer)->getJson('/api/v1/announcements')->assertJsonCount(0, 'data');
    }

    public function test_a_closed_announcement_goes_with_the_person_or_the_announcement(): void
    {
        $first = Announcement::query()->create(['message' => 'One', 'tone' => 'info', 'starts_at' => now()->subMinute()]);
        $second = Announcement::query()->create(['message' => 'Two', 'tone' => 'info', 'starts_at' => now()->subMinute()]);
        $person = User::factory()->create();
        $first->dismissedBy()->attach([$person->id, $this->astrologer->id], ['created_at' => now()]);
        $second->dismissedBy()->attach($this->astrologer->id, ['created_at' => now()]);

        $person->delete();
        $this->assertDatabaseCount('announcement_dismissals', 2);

        $first->delete();
        $this->assertDatabaseCount('announcement_dismissals', 1);
    }
}
