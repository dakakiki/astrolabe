<?php

namespace App\Models;

use App\Enums\AnnouncementTone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A notice from the operator to every astrologer (Admin → Announcements): a banner in the
 * app from `starts_at` until `ends_at`, or until removed when there is no end. Plain text;
 * links in it become clickable in the app. Not a tenant row — it belongs to everyone. A
 * person who closes it does not see it again (`announcement_dismissals`).
 *
 * @property AnnouncementTone $tone
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 */
class Announcement extends Model
{
    /** Longer would not fit a banner. */
    public const MAX_LENGTH = 500;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tone' => AnnouncementTone::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Who closed it.
     *
     * @return BelongsToMany<User, $this>
     */
    public function dismissedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_dismissals')->withPivot('created_at');
    }

    /**
     * Shown now: started, and not ended.
     *
     * @param  Builder<self>  $query
     */
    public function scopeShowing(Builder $query): void
    {
        $query->where('starts_at', '<=', now())
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /** "scheduled", "showing" or "ended", for the admin's list. */
    public function state(): string
    {
        return match (true) {
            $this->starts_at->isFuture() => 'scheduled',
            $this->ends_at !== null && ! $this->ends_at->isFuture() => 'ended',
            default => 'showing',
        };
    }
}
