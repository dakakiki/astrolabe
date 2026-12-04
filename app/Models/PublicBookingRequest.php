<?php

namespace App\Models;

use App\Enums\LocationType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * A booking asked for on the public booking page (docs/spec/12, "Javna stranica za
 * zakazivanje") while its email address is not confirmed yet: the practice, the service,
 * the time, the person's name, address and message. Nothing is booked and no client exists
 * until the emailed link or code comes back (ConfirmPublicBooking); then `appointment_id`
 * points at the request it became. Link and code work once, for `portal.public_booking.minutes`,
 * five wrong codes end it, and `data:prune` removes it a day later.
 *
 * Not a tenant model: it is found by its token, before any practice is open. The link token
 * is stored as SHA-256, the code as an HMAC with the application key (PortalLoginToken).
 *
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 * @property LocationType|null $location_type
 * @property int $attempts
 */
class PublicBookingRequest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
            'location_type' => LocationType::class,
            'attempts' => 'integer',
        ];
    }

    /**
     * A new request with its link token and code (shown once, in the email). The same
     * address's earlier open request for this practice is replaced.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: self, 1: string, 2: string} the row, the link token, the code
     */
    public static function issue(Workspace $workspace, array $attributes, Request $request): array
    {
        $token = Str::random(48);
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        static::query()->open()
            ->where('workspace_id', $workspace->getKey())
            ->where('email', $attributes['email'])
            ->update(['used_at' => now()]);

        $userAgent = $request->userAgent();

        $row = static::query()->create([
            ...$attributes,
            'workspace_id' => $workspace->getKey(),
            'token_hash' => PortalLoginToken::hash($token),
            'code_hash' => PortalLoginToken::codeHash($code),
            'expires_at' => now()->addMinutes(config('portal.public_booking.minutes')),
            'ip_address' => $request->ip(),
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
        ]);

        return [$row, $token, $code];
    }

    public static function findOpenByToken(mixed $token): ?self
    {
        if (! is_string($token) || $token === '' || strlen($token) > 128) {
            return null;
        }

        return static::query()->open()->where('token_hash', PortalLoginToken::hash($token))->first();
    }

    /** The address's latest open request, for its code (typed on the page that asked). */
    public static function openFor(string $email): ?self
    {
        return static::query()->open()->where('email', $email)->latest('id')->first();
    }

    public function codeMatches(string $code): bool
    {
        return hash_equals($this->code_hash, PortalLoginToken::codeHash($code));
    }

    /**
     * Unused, unexpired, and with tries left.
     *
     * @param  Builder<PublicBookingRequest>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->where('attempts', '<', config('portal.code_attempts'));
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * The service, read without the workspace scope (no practice is open yet).
     *
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withoutGlobalScopes();
    }

    /** The link in the email; the token after "#", so it never reaches a server log. */
    public static function url(string $token): string
    {
        return config('portal.url').'/booking-request#'.$token;
    }
}
