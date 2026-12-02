<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Notifications\InAppMessage;
use App\Support\Notifications\MailLook;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To every member when the owner schedules the practice for deletion: the day
 * it goes, how to cancel, and what to do if nobody asked for it. When the sweep
 * scheduled it after 90 days read-only (`unpaid`, docs/spec/07), the email says a
 * plan keeps the practice instead: that deletion cannot be cancelled without one.
 */
class PracticeDeletionScheduled extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public bool $deleteWhenMissingModels = true;

    public const PREFERENCE = 'practice_deletion_scheduled';

    public function __construct(
        public readonly string $practice,
        public readonly string $deletesAt,
        public readonly ?int $workspaceId = null,
        public readonly bool $unpaid = false,
    ) {}

    /**
     * Email, in the app or both, as the person chose (Settings → Notifications).
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? $notifiable->notificationPreferences()->via(self::PREFERENCE) : ['mail'];
    }

    /**
     * @param  User  $notifiable
     */
    public function toMail(object $notifiable): MailMessage
    {
        $date = CarbonImmutable::parse($this->deletesAt)
            ->setTimezone($notifiable->timezone ?: 'UTC')
            ->locale(app()->getLocale())
            ->isoFormat('LL');

        $message = (new MailMessage)
            ->subject(__('notifications.deletion_scheduled.subject', ['date' => $date]))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('notifications.deletion_scheduled.line', ['practice' => $this->practice, 'date' => $date]));

        if ($this->unpaid) {
            return MailLook::forAstrologer($message
                ->line(__('notifications.deletion_scheduled.unpaid', ['days' => config('astrolabe.subscription.read_only_days')]))
                ->action(__('notifications.deletion_scheduled.action'), url('/practice-deletion')));
        }

        return MailLook::forAstrologer($message
            ->line(__('notifications.deletion_scheduled.cancel'))
            ->action(__('notifications.deletion_scheduled.action'), url('/practice-deletion'))
            ->line(__('notifications.deletion_scheduled.not_you')));
    }

    public function toInApp(User $notifiable): InAppMessage
    {
        return new InAppMessage(self::PREFERENCE, $this->workspaceId, ['deletes_at' => $this->deletesAt]);
    }
}
