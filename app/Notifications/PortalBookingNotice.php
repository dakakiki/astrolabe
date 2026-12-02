<?php

namespace App\Notifications;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Notifications\ClientAppointmentFacts;
use App\Support\Notifications\InAppMessage;
use App\Support\Notifications\MailLook;
use App\Support\Notifications\NotificationPreferences;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the astrologer about what a client did in the portal (docs/spec/12,
 * "Mejlovi (9b)"; Settings → Notifications → "New portal booking"): a new
 * booking, a request to confirm or decline, a move (or a request to move a
 * confirmed appointment, docs/spec/12), a cancellation. Generic on
 * purpose, like the reminders: the time on the astrologer's clock with its
 * zone, the service and a link to the calendar — never the client's name or
 * the message they left; the details open after signing in.
 *
 * Queued for the end of the astrologer's quiet hours when it happens inside
 * them (NotifyAstrologerOfPortalBooking).
 */
class PortalBookingNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public const BOOKED = 'booked';

    public const REQUESTED = 'requested';

    public const MOVED = 'moved';

    /** A client asks to move a confirmed appointment; the astrologer confirms or declines it. */
    public const MOVE_REQUESTED = 'move_requested';

    public const CANCELLED = 'cancelled';

    public int $tries = 3;

    // The account may be deleted (with its practice) before the queue gets here.
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public readonly string $kind,
        public readonly int $appointmentId,
        public readonly ?string $service,
        public readonly string $startsAt,
        public readonly string $endsAt,
        public readonly ?string $previousStartsAt = null,
        public readonly ?string $previousEndsAt = null,
        public readonly ?int $workspaceId = null,
    ) {}

    /** Its row in Settings → Notifications: one per kind (NotificationPreferences::KINDS). */
    public function preference(): string
    {
        return 'portal_'.$this->kind;
    }

    /** A new booking — or a request, while the practice confirms bookings by hand. */
    public static function booked(Appointment $appointment): self
    {
        $kind = $appointment->status === AppointmentStatus::Requested ? self::REQUESTED : self::BOOKED;

        return self::make($kind, $appointment);
    }

    public static function moved(Appointment $appointment, CarbonImmutable $previousStart, CarbonImmutable $previousEnd): self
    {
        return self::make(self::MOVED, $appointment, $previousStart, $previousEnd);
    }

    /** The new time is the one asked for; the appointment's own time is the "from". */
    public static function moveRequested(Appointment $appointment): self
    {
        return new self(
            self::MOVE_REQUESTED,
            (int) $appointment->getKey(),
            ClientAppointmentFacts::serviceName($appointment),
            $appointment->proposed_starts_at->toIso8601ZuluString(),
            $appointment->proposed_ends_at->toIso8601ZuluString(),
            $appointment->starts_at->toIso8601ZuluString(),
            $appointment->ends_at->toIso8601ZuluString(),
            (int) $appointment->workspace_id,
        );
    }

    public static function cancelled(Appointment $appointment): self
    {
        return self::make(self::CANCELLED, $appointment);
    }

    private static function make(string $kind, Appointment $appointment, ?CarbonImmutable $previousStart = null, ?CarbonImmutable $previousEnd = null): self
    {
        return new self(
            $kind,
            (int) $appointment->getKey(),
            ClientAppointmentFacts::serviceName($appointment),
            $appointment->starts_at->toIso8601ZuluString(),
            $appointment->ends_at->toIso8601ZuluString(),
            $previousStart?->toIso8601ZuluString(),
            $previousEnd?->toIso8601ZuluString(),
            (int) $appointment->workspace_id,
        );
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * Email, in the app or both, as the astrologer chose for this kind.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? $notifiable->notificationPreferences()->via($this->preference()) : ['mail'];
    }

    /**
     * Checked again when the queue gets to it (it may have waited for quiet
     * hours to end): still the astrologer's appointment, the practice still
     * open and not read-only, the notice still wanted on this channel — and a request still waiting for an answer
     * (for a move: still asking for the same time).
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        $wanted = $channel === 'mail' ? NotificationPreferences::MAIL : NotificationPreferences::APP;

        if (! $notifiable instanceof User || ! $notifiable->notificationPreferences()->wants($this->preference(), $wanted)) {
            return false;
        }

        $appointment = Appointment::withoutGlobalScope(WorkspaceScope::class)->find($this->appointmentId);

        return $appointment !== null
            && (int) $appointment->assigned_user_id === (int) $notifiable->getKey()
            && Workspace::query()->whereKey($appointment->workspace_id)->whereNull('deletes_at')->notReadOnly()->exists()
            && ($this->kind !== self::REQUESTED || $appointment->status === AppointmentStatus::Requested)
            && ($this->kind !== self::MOVE_REQUESTED || (
                $appointment->status === AppointmentStatus::Scheduled
                && $appointment->proposed_starts_at?->equalTo(CarbonImmutable::parse($this->startsAt)) === true
            ));
    }

    /**
     * @param  User  $notifiable
     */
    public function toMail(object $notifiable): MailMessage
    {
        $zone = $notifiable->timezone ?: 'UTC';
        $start = $this->local($this->startsAt, $zone);
        $asks = $this->kind === self::REQUESTED || $this->kind === self::MOVE_REQUESTED;
        $values = [
            'when' => $this->span($this->startsAt, $this->endsAt, $zone),
            'zone' => $zone,
        ];

        if ($this->kind === self::MOVED || $this->kind === self::MOVE_REQUESTED) {
            $values['from'] = $this->span((string) $this->previousStartsAt, (string) $this->previousEndsAt, $zone);
        }

        // A move asked for opens the calendar where the appointment still is.
        $day = $this->kind === self::MOVE_REQUESTED ? $this->local((string) $this->previousStartsAt, $zone) : $start;

        return MailLook::forAstrologer((new MailMessage)
            ->subject(__("notifications.portal_booking.{$this->kind}.subject", ['when' => $start->isoFormat('ddd ll, LT')]))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__("notifications.portal_booking.{$this->kind}.line", $values))
            ->lineIf(filled($this->service), __('notifications.portal_booking.service', ['service' => (string) $this->service]))
            ->lineIf($asks, __("notifications.portal_booking.{$this->kind}.confirm"))
            ->action(
                __($asks ? "notifications.portal_booking.{$this->kind}.action" : 'notifications.portal_booking.action'),
                url('/calendar').'?'.http_build_query([
                    'date' => $day->format('Y-m-d'),
                    'appointment' => $this->appointmentId,
                ]),
            )
            ->line(__('notifications.portal_booking.private'))
            ->line(__('notifications.portal_booking.settings', ['url' => url('/settings/notifications')])));
    }

    /** "Monday, October 5, 2026, 3:00 PM – 4:00 PM" (the zone follows once). */
    private function span(string $startsAt, string $endsAt, string $zone): string
    {
        $start = $this->local($startsAt, $zone);
        $end = $this->local($endsAt, $zone);

        return __('notifications.portal_booking.span', [
            'day' => $start->isoFormat('dddd, LL'),
            'start' => $start->isoFormat('LT'),
            'end' => $end->isoFormat('LT'),
        ]);
    }

    private function local(string $iso, string $zone): CarbonImmutable
    {
        return CarbonImmutable::parse($iso)->setTimezone($zone)->locale(app()->getLocale());
    }

    /** In the app: the appointment and its times; the client's name is read when the list is shown. */
    public function toInApp(User $notifiable): InAppMessage
    {
        return new InAppMessage($this->preference(), $this->workspaceId, array_filter([
            'appointment_id' => $this->appointmentId,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'previous_starts_at' => $this->previousStartsAt,
            'previous_ends_at' => $this->previousEndsAt,
        ], fn ($value) => $value !== null));
    }
}
