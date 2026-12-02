<?php

namespace App\Actions\Workspaces;

use App\Enums\AuditEvent;
use App\Enums\MembershipStatus;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\PracticeDeletionCancelled;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\Notification;

/**
 * Takes a practice off the deletion schedule (Phase 8b): it opens again as it was, and
 * every active member is told. Two callers: the owner (Settings → Your data, `$by`), and
 * FreemiusSync when a plan is bought for a practice the sweep scheduled for deletion after
 * 90 read-only days (docs/spec/07, B2; `$by` null, `cause` plan). Audit entries take the
 * current workspace, so a job calls this inside CurrentWorkspace::run.
 */
final class CancelPracticeDeletion
{
    /**
     * @return bool false when it was not scheduled (any more): nothing changed, nobody was told
     */
    public function handle(Workspace $workspace, ?User $by = null, ?string $cause = null): bool
    {
        // One conditional update, so two cancellations at the same moment tell people once.
        $claimed = Workspace::query()
            ->whereKey($workspace->getKey())
            ->whereNotNull('deletes_at')
            ->update([
                'deletion_requested_at' => null,
                'deletion_requested_by' => null,
                'deletes_at' => null,
            ]);

        if ($claimed !== 1) {
            return false;
        }

        $workspace->refresh();

        Audit::record(AuditEvent::PracticeDeletionCancelled, $workspace, ['cause' => $cause], $by);

        Notification::send(
            $workspace->users()->wherePivot('status', MembershipStatus::Active->value)->get(),
            new PracticeDeletionCancelled($workspace->name, (int) $workspace->getKey()),
        );

        return true;
    }
}
