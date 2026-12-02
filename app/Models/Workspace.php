<?php

namespace App\Models;

use App\Astrology\ValueObjects\AspectSettings;
use App\Enums\Ayanamsa;
use App\Enums\HouseSystem;
use App\Enums\Plan;
use App\Enums\SubscriptionStatus;
use App\Enums\ZodiacMode;
use App\Support\Subscription\Subscription;
use Carbon\CarbonImmutable;
use Database\Factories\WorkspaceFactory;
use DateTimeZone;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Throwable;

/**
 * The business space of one astrologer or studio; the tenant boundary.
 *
 * @property HouseSystem $default_house_system
 * @property ZodiacMode $default_zodiac_mode
 * @property Ayanamsa|null $default_ayanamsa
 * @property array<string, mixed>|null $aspect_orbs
 * @property array<string, mixed>|null $transit_orbs
 * @property CarbonImmutable|null $deletion_requested_at
 * @property CarbonImmutable|null $deletes_at when a practice scheduled for deletion goes for good
 * @property string|null $display_name the name clients see in the portal (Phase 9a), otherwise `name`
 * @property string|null $logo_path on the attachments disk (PracticeLogo)
 * @property string|null $brand_color "#rrggbb", the portal's main colour
 * @property int|null $freemius_user_id the buyer at Freemius (B2): the Customer Portal opens for them
 * @property int|null $freemius_license_id the license the practice pays with; written by FreemiusSync only
 * @property string|null $billing_cycle "monthly" | "annual"
 * @property CarbonImmutable|null $subscription_synced_at when Freemius was last asked
 */
#[Fillable([
    'name', 'display_name', 'brand_color', 'default_locale', 'timezone', 'default_currency',
    'default_house_system', 'default_zodiac_mode', 'default_ayanamsa', 'aspect_orbs', 'transit_orbs',
])]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Workspace $workspace) {
            $workspace->slug ??= static::uniqueSlugFor($workspace->name);
        });
    }

    protected function casts(): array
    {
        return [
            'default_house_system' => HouseSystem::class,
            'default_zodiac_mode' => ZodiacMode::class,
            'default_ayanamsa' => Ayanamsa::class,
            'aspect_orbs' => 'array',
            'transit_orbs' => 'array',
            'deletion_requested_at' => 'immutable_datetime',
            'deletes_at' => 'immutable_datetime',
            'plan' => Plan::class,
            'subscription_status' => SubscriptionStatus::class,
            'trial_ends_at' => 'immutable_datetime',
            'current_period_ends_at' => 'immutable_datetime',
            'grace_ends_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
            'subscription_notices' => 'array',
            'freemius_user_id' => 'integer',
            'freemius_license_id' => 'integer',
            'subscription_synced_at' => 'immutable_datetime',
        ];
    }

    /** The trial or plan and what it allows right now (docs/spec/07, B1). */
    public function subscription(): Subscription
    {
        return Subscription::for($this);
    }

    /**
     * Practices that are not read-only: the same rule as Subscription::isReadOnly(), in
     * SQL. A trial, a grace or a cancelled period still running, or an active plan.
     */
    public function scopeNotReadOnly(Builder $query): void
    {
        $now = now();
        $status = $query->qualifyColumn('subscription_status');

        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->where($status, SubscriptionStatus::Trialing->value)
                ->where(fn (Builder $q) => $q->whereNull($query->qualifyColumn('trial_ends_at'))
                    ->orWhere($query->qualifyColumn('trial_ends_at'), '>', $now)))
            ->orWhere($status, SubscriptionStatus::Active->value)
            ->orWhere(fn (Builder $q) => $q->where($status, SubscriptionStatus::PastDue->value)
                ->where($query->qualifyColumn('grace_ends_at'), '>', $now))
            ->orWhere(fn (Builder $q) => $q->where($status, SubscriptionStatus::Cancelled->value)
                ->where($query->qualifyColumn('current_period_ends_at'), '>', $now)));
    }

    /**
     * Practices whose client portal is open: not closing, not read-only, and on the
     * Professional plan (docs/spec/07). The clients of the others are paused, not revoked.
     */
    public function scopePortalOpen(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('deletes_at'))
            ->where($query->qualifyColumn('plan'), Plan::Professional->value)
            ->where($query->qualifyColumn('subscription_status'), '!=', SubscriptionStatus::Trialing->value)
            ->notReadOnly();
    }

    /**
     * Scheduled for deletion by its owner (Settings → Your data): closed until the
     * deletion is cancelled or carried out (docs/spec/06, "Pravna priprema").
     */
    public function isPendingDeletion(): bool
    {
        return $this->deletes_at !== null;
    }

    /** What clients see in the portal and its emails. */
    public function portalName(): string
    {
        return filled($this->display_name) ? $this->display_name : $this->name;
    }

    /**
     * @return HasMany<WorkspaceExport, $this>
     */
    public function exports(): HasMany
    {
        return $this->hasMany(WorkspaceExport::class);
    }

    /** The aspects and orbs this workspace works with, over the defaults. */
    public function aspectSettings(): AspectSettings
    {
        return AspectSettings::fromArray($this->aspect_orbs);
    }

    /** The aspects and orbs it reads transits to a natal chart with. */
    public function transitSettings(): AspectSettings
    {
        return AspectSettings::transitsFromArray($this->transit_orbs);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')
            ->using(Membership::class)
            ->as('membership')
            ->withPivot(['role', 'status'])
            ->withTimestamps();
    }

    /**
     * The methods this workspace works with, built-in or its own.
     *
     * @return BelongsToMany<AstrologyMethod, $this>
     */
    public function astrologyMethods(): BelongsToMany
    {
        return $this->belongsToMany(AstrologyMethod::class, 'workspace_astrology_method')
            ->withPivot('is_default');
    }

    /**
     * Methods this workspace created itself.
     *
     * @return HasMany<AstrologyMethod, $this>
     */
    public function ownAstrologyMethods(): HasMany
    {
        return $this->hasMany(AstrologyMethod::class);
    }

    /** The country of the practice's time zone, e.g. "RS" for Europe/Belgrade; null for UTC. */
    public function countryCode(): ?string
    {
        try {
            $code = (new DateTimeZone($this->timezone))->getLocation()['country_code'] ?? null;
        } catch (Throwable) {
            return null;
        }

        return $code && $code !== '??' ? $code : null;
    }

    /**
     * Slugs will appear in public booking URLs (Phase 9), so they are stable,
     * never reused and not derived from anything the user can later change.
     */
    public static function uniqueSlugFor(string $name): string
    {
        $base = Str::limit(Str::slug($name), 60, '') ?: 'practice';

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (static::where('slug', $slug)->exists());

        return $slug;
    }
}
