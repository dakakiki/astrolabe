<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The operator's announcements as banners in the app (Admin → Announcements): those shown
 * now that this person has not closed, newest first. Closing one is the person's own — it
 * works while the practice is read-only or closing, too.
 */
class AnnouncementController extends Controller
{
    /** More at once would push the page down. */
    private const SHOWN = 3;

    public function index(Request $request): JsonResponse
    {
        $announcements = Announcement::query()
            ->showing()
            ->whereDoesntHave('dismissedBy', fn ($query) => $query->whereKey($request->user()->getKey()))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->limit(self::SHOWN)
            ->get();

        return response()->json([
            'data' => $announcements->map(fn (Announcement $announcement) => [
                'id' => $announcement->id,
                'message' => $announcement->message,
                'tone' => $announcement->tone->value,
                'starts_at' => $announcement->starts_at->toIso8601ZuluString(),
            ]),
        ]);
    }

    public function dismiss(Request $request, Announcement $announcement): Response
    {
        $announcement->dismissedBy()->syncWithoutDetaching([
            $request->user()->getKey() => ['created_at' => now()],
        ]);

        return response()->noContent();
    }
}
