<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AnnouncementTone;
use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Announcements: a banner for every astrologer in the app (maintenance, news),
 * from a start until an end or until removed. The audit log keeps which one and when,
 * not the words.
 */
class AdminAnnouncementController extends Controller
{
    public function index(): JsonResponse
    {
        $announcements = Announcement::query()
            ->with('author')
            ->withCount('dismissedBy')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(25);

        Audit::record(AuditEvent::AdminViewed, properties: ['screen' => 'announcements']);

        return response()->json([
            'data' => collect($announcements->items())->map(fn (Announcement $announcement) => $this->row($announcement)),
            'meta' => [
                'current_page' => $announcements->currentPage(),
                'from' => $announcements->firstItem(),
                'to' => $announcements->lastItem(),
                'last_page' => $announcements->lastPage(),
                'total' => $announcements->total(),
                'per_page' => $announcements->perPage(),
                'max_length' => Announcement::MAX_LENGTH,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $announcement = Announcement::query()->create([
            ...$this->validated($request),
            'created_by' => $request->user()->getKey(),
        ]);

        $this->audit($announcement, 'published');

        return response()->json(['data' => $this->row($announcement->load('author')->loadCount('dismissedBy'))], 201);
    }

    public function update(Request $request, Announcement $announcement): JsonResponse
    {
        $announcement->update($this->validated($request));

        $this->audit($announcement, 'changed');

        return response()->json(['data' => $this->row($announcement->load('author')->loadCount('dismissedBy'))]);
    }

    public function destroy(Announcement $announcement): Response
    {
        $announcement->delete();

        Audit::record(AuditEvent::AdminAnnouncementRemoved, properties: ['announcement' => $announcement->id]);

        return response()->noContent();
    }

    /**
     * Without a start it shows from now; without an end until removed. The times come as the
     * operator's wall clock with `timezone` (as the form sends them), or with an offset.
     *
     * @return array{message: string, tone: AnnouncementTone, starts_at: CarbonImmutable, ends_at: CarbonImmutable|null}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.Announcement::MAX_LENGTH],
            'tone' => ['required', Rule::enum(AnnouncementTone::class)],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'timezone' => ['nullable', 'timezone:all_with_bc'],
        ]);

        $zone = $data['timezone'] ?? 'UTC';
        $startsAt = isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at'], $zone)->utc() : CarbonImmutable::now();
        $endsAt = isset($data['ends_at']) ? CarbonImmutable::parse($data['ends_at'], $zone)->utc() : null;

        if ($endsAt !== null && ! $endsAt->isFuture()) {
            throw ValidationException::withMessages(['ends_at' => __('admin.announcement_already_over')]);
        }

        if ($endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages(['ends_at' => __('admin.announcement_ends_before_start')]);
        }

        return [
            'message' => trim($data['message']),
            'tone' => AnnouncementTone::from($data['tone']),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ];
    }

    private function audit(Announcement $announcement, string $action): void
    {
        Audit::record(AuditEvent::AdminAnnouncementSaved, properties: [
            'announcement' => $announcement->id,
            'action' => $action,
            'tone' => $announcement->tone->value,
            'starts_at' => $announcement->starts_at->toIso8601ZuluString(),
            'ends_at' => $announcement->ends_at?->toIso8601ZuluString(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Announcement $announcement): array
    {
        return [
            'id' => $announcement->id,
            'message' => $announcement->message,
            'tone' => $announcement->tone->value,
            'starts_at' => $announcement->starts_at->toIso8601ZuluString(),
            'ends_at' => $announcement->ends_at?->toIso8601ZuluString(),
            'state' => $announcement->state(),
            'dismissed' => (int) $announcement->dismissed_by_count,
            'author' => $announcement->author ? ['id' => $announcement->author->id, 'name' => $announcement->author->name] : null,
            'created_at' => $announcement->created_at?->toIso8601ZuluString(),
            'updated_at' => $announcement->updated_at?->toIso8601ZuluString(),
        ];
    }
}
