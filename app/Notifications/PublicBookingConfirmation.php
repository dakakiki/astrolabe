<?php

namespace App\Notifications;

use App\Models\PublicBookingRequest;
use App\Support\Notifications\MailLook;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the address given on a practice's public booking page (docs/spec/12, "Javna
 * stranica za zakazivanje"): confirm it with the link or the code, and the request
 * goes to the practice. Anyone can type any address there, so the email says only
 * what the practice itself wrote — its name, the service, the time asked for — and
 * never a word the person typed (their name, their message).
 *
 * Plain values only: a queue worker has no current practice.
 */
class PublicBookingConfirmation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $workspaceId,
        public readonly string $practice,
        public readonly string $service,
        public readonly string $startsAt,
        public readonly string $endsAt,
        public readonly string $zone,
        private readonly string $token,
        private readonly string $code,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $start = $this->local($this->startsAt);
        $end = $this->local($this->endsAt);
        $when = __('portal.mail.booking.when', [
            'day' => $start->isoFormat('dddd, LL'),
            'start' => $start->isoFormat('LT'),
            'end' => $end->isoFormat('LT'),
            'zone' => $this->zone,
        ]);
        $values = ['practice' => $this->practice, 'when' => $when];

        return MailLook::forClient((new MailMessage)
            ->subject(__('portal.mail.public_booking.subject', ['practice' => $this->practice]))
            ->greeting(__('portal.mail.booking.greeting_anonymous'))
            ->line(__('portal.mail.public_booking.intro', $values))
            ->line(__('portal.mail.booking.service', ['service' => $this->service]))
            ->action(__('portal.mail.public_booking.action'), PublicBookingRequest::url($this->token))
            ->line(__('portal.mail.public_booking.code', ['code' => $this->code]))
            ->line(__('portal.mail.public_booking.expires', ['minutes' => config('portal.public_booking.minutes')]))
            ->line(__('portal.mail.public_booking.next', $values))
            ->line(__('portal.mail.public_booking.ignore')), $this->workspaceId, $this->practice, settings: false);
    }

    private function local(string $iso): CarbonImmutable
    {
        return CarbonImmutable::parse($iso)->setTimezone($this->zone)->locale(app()->getLocale());
    }
}
