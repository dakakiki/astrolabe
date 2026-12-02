<?php

namespace App\Actions\Workspaces;

use App\Enums\AuditEvent;
use App\Enums\MembershipStatus;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\PracticeDeletionScheduled;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/**
 * Schedules a practice for deletion (docs/spec/06, Phase 8b): for
 * `practice_deletion_days` it is closed, then `data:prune` deletes it for good
 * (DeletePractice). Every active member is told by email.
 *
 * Two callers: the owner from Settings → Your data (`$by`), and `subscriptions:sweep`
 * when a practice has been read-only for 90 days without a plan (`$by` null; docs/spec/07,
 * "Trial"). That one is audited as the system's and its email says a plan keeps it.
 * Audit entries take the current workspace, so the sweep calls this inside CurrentWorkspace::run.
 */
final class SchedulePracticeDeletion
{
    /**
     * @return bool false when the practice was already scheduled: nothing changed, nobody was told
     */
    public function handle(Workspace $workspace, ?User $by = null): bool
    {
        $days = (int) config('astrolabe.retention.practice_deletion_days');
        $now = CarbonImmutable::now();

        // One conditional update, so a double request — or a request and the sweep at the
        // same moment — schedules it, audits it and sends the emails once.
        $claimed = Workspace::query()
            ->whereKey($workspace->getKey())
            ->whereNull('deletes_at')
            ->update([
                'deletion_requested_at' => $now,
                'deletion_requested_by' => $by?->getKey(),
                'deletes_at' => $now->addDays($days),
            ]);

        if ($claimed !== 1) {
            return false;
        }

        $workspace->refresh();

        if ($by !== null) {
            Audit::record(AuditEvent::PracticeDeletionRequested, $workspace, ['days' => $days], $by);
        } else {
            Audit::system(AuditEvent::PracticeDeletionRequested, $workspace, ['days' => $days, 'cause' => 'read_only']);
        }

        Notification::send(
            $workspace->users()->wherePivot('status', MembershipStatus::Active->value)->get(),
            new PracticeDeletionScheduled(
                $workspace->name,
                $workspace->deletes_at->toIso8601ZuluString(),
                (int) $workspace->getKey(),
                unpaid: $by === null,
            ),
        );

        return true;
    }
}
