<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Workspaces\CancelPracticeDeletion;
use App\Actions\Workspaces\SchedulePracticeDeletion;
use App\Http\Controllers\Controller;
use App\Http\Resources\WorkspaceResource;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deleting the practice and the accounts that belong only to it (Settings →
 * Your data; docs/spec/06). The owner schedules it with their password; for
 * `practice_deletion_days` the practice is closed and the deletion can be
 * cancelled, then `data:prune` deletes everything (DeletePractice). Every
 * member is told by email both times.
 */
class WorkspaceDeletionController extends Controller
{
    public function store(Request $request, CurrentWorkspace $current, SchedulePracticeDeletion $schedule): WorkspaceResource
    {
        $workspace = $current->get();
        Gate::authorize('delete', $workspace);

        $request->validate(['password' => ['required', 'string', 'current_password']]);

        abort_if($workspace->isPendingDeletion(), Response::HTTP_CONFLICT, __('workspaces.already_pending_deletion'));
        // Another request (or the sweep) may have scheduled it since the line above.
        abort_unless($schedule->handle($workspace, $request->user()), Response::HTTP_CONFLICT, __('workspaces.already_pending_deletion'));

        return WorkspaceResource::make($workspace);
    }

    public function destroy(Request $request, CurrentWorkspace $current, CancelPracticeDeletion $cancel): WorkspaceResource
    {
        $workspace = $current->get();
        Gate::authorize('delete', $workspace);

        abort_unless($workspace->isPendingDeletion(), Response::HTTP_CONFLICT, __('workspaces.not_pending_deletion'));

        // Scheduled by `subscriptions:sweep` after 90 days read-only (docs/spec/07): cancelling
        // would only leave it read-only, and the next sweep would schedule it again. A plan
        // brings it back; once the practice is not read-only any more, cancelling works.
        abort_if(
            $workspace->deletion_requested_by === null && $workspace->subscription()->isReadOnly(),
            Response::HTTP_CONFLICT,
            __('workspaces.deletion_needs_plan', ['days' => config('astrolabe.subscription.read_only_days')]),
        );

        // Another request, or a plan bought a moment ago (FreemiusSync), may have cancelled it since.
        abort_unless($cancel->handle($workspace, $request->user()), Response::HTTP_CONFLICT, __('workspaces.not_pending_deletion'));

        return WorkspaceResource::make($workspace);
    }
}
