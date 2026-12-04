<?php

namespace App\Support\Booking;

use App\Models\BookingPolicy;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentWorkspace;

/**
 * The practice's public booking page (docs/spec/12, "Javna stranica za zakazivanje"):
 * portal.astrolabepractice.com/book/<practice>, where someone who is not a client yet
 * asks for a time.
 *
 * The page opens only while all of this holds: the practice's portal is open (not
 * closing, on the Professional plan outside the trial and read-only — docs/spec/07),
 * booking is switched on, the owner switched the page on, and there is an astrologer
 * to book with. Otherwise the page is not found, whatever the reason.
 */
final class PublicBooking
{
    public static function url(string $slug): string
    {
        return config('portal.url').'/book/'.$slug;
    }

    /** The practice behind a page address, or null while its page is not open. */
    public static function practice(mixed $slug): ?Workspace
    {
        if (! is_string($slug) || $slug === '' || strlen($slug) > 80) {
            return null;
        }

        $workspace = Workspace::query()->portalOpen()->where('slug', $slug)->first();

        return $workspace !== null && self::open($workspace) ? $workspace : null;
    }

    /** Whether the practice's page takes requests now (its portal is assumed open). */
    public static function open(Workspace $workspace): bool
    {
        return app(CurrentWorkspace::class)->run($workspace, function () {
            $policy = BookingPolicy::current();

            return $policy->enabled && $policy->public_page && $policy->astrologer() !== null;
        });
    }

    /** Workspace::scopePortalOpen() for one practice, then open(). */
    public static function available(?Workspace $workspace): bool
    {
        return $workspace !== null
            && Workspace::query()->portalOpen()->whereKey($workspace->getKey())->exists()
            && self::open($workspace);
    }
}
