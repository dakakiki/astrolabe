<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuditEvent;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceExport;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/**
 * Admin → Deletions & exports (docs/spec/02, "Admin"): practices scheduled for deletion
 * (by their owner, or by the sweep after 90 read-only days) and when they go; read-only
 * practices and the day the sweep will schedule theirs; and the practice exports that
 * still exist (they are deleted a few days after they are ready). Only names, dates,
 * states and sizes — never what is inside. Earlier ones are in the audit log.
 */
class AdminDataRequestController extends Controller
{
    /** Exports live a few days, so this is all of them in practice. */
    private const EXPORTS = 100;

    public function show(): JsonResponse
    {
        $owners = fn ($query) => $query->wherePivot('role', WorkspaceRole::Owner->value);

        $scheduled = Workspace::query()
            ->whereNotNull('deletes_at')
            ->with(['users' => $owners])
            ->orderBy('deletes_at')
            ->orderBy('id')
            ->get();

        $requesters = User::query()
            ->whereKey($scheduled->pluck('deletion_requested_by')->filter()->unique()->all())
            ->get()
            ->keyBy('id');

        $readOnly = Workspace::query()
            ->whereNull('deletes_at')
            ->whereNotIn('id', Workspace::query()->notReadOnly()->select('id'))
            ->with(['users' => $owners])
            ->get()
            ->sortBy(fn (Workspace $workspace) => $workspace->subscription()->deletionScheduledOn()?->getTimestamp() ?? PHP_INT_MAX)
            ->values();

        $exports = WorkspaceExport::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->with(['workspace', 'requester'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::EXPORTS)
            ->get();

        Audit::record(AuditEvent::AdminViewed, properties: ['screen' => 'data_requests']);

        return response()->json([
            'data' => [
                'deletions' => $scheduled->map(fn (Workspace $workspace) => [
                    'practice' => $this->practice($workspace),
                    'owner' => $this->owner($workspace->users),
                    'requested_at' => $workspace->deletion_requested_at?->toIso8601ZuluString(),
                    // Nobody: the sweep, after the practice was read-only for 90 days.
                    'requested_by' => ($by = $requesters->get($workspace->deletion_requested_by))
                        ? ['id' => $by->id, 'name' => $by->name]
                        : null,
                    'by_system' => $workspace->deletion_requested_by === null,
                    'deletes_at' => $workspace->deletes_at?->toIso8601ZuluString(),
                ]),
                'read_only' => $readOnly->map(fn (Workspace $workspace) => [
                    'practice' => $this->practice($workspace),
                    'owner' => $this->owner($workspace->users),
                    'status' => $workspace->subscription()->status()->value,
                    'read_only_since' => $workspace->subscription()->readOnlySince()?->toIso8601ZuluString(),
                    'deletion_scheduled_on' => $workspace->subscription()->deletionScheduledOn()?->toIso8601ZuluString(),
                ]),
                'exports' => $exports->map(fn (WorkspaceExport $export) => [
                    'id' => $export->id,
                    'practice' => $export->workspace ? $this->practice($export->workspace) : null,
                    'requested_by' => $export->requester
                        ? ['id' => $export->requester->id, 'name' => $export->requester->name, 'email' => $export->requester->email]
                        : null,
                    'status' => $export->status->value,
                    'file_size' => $export->file_size,
                    'created_at' => $export->created_at?->toIso8601ZuluString(),
                    'completed_at' => $export->completed_at?->toIso8601ZuluString(),
                    'expires_at' => $export->expires_at?->toIso8601ZuluString(),
                ]),
            ],
        ]);
    }

    /**
     * @return array{id: int, name: string}
     */
    private function practice(Workspace $workspace): array
    {
        return ['id' => $workspace->id, 'name' => $workspace->name];
    }

    /**
     * @param  Collection<int, User>  $owners
     * @return array{id: int, name: string, email: string}|null
     */
    private function owner(Collection $owners): ?array
    {
        $owner = $owners->first();

        return $owner ? ['id' => $owner->id, 'name' => $owner->name, 'email' => $owner->email] : null;
    }
}
