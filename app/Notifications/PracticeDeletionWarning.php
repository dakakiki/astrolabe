<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Notifications\MailLook;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To the owner of a read-only practice 14 and 3 days (`deletion_warning_days`) before
 * its deletion is scheduled for want of a plan (docs/spec/07, "Trial"): the day, what
 * goes then, and that a plan or an export keeps the data.
 */
class PracticeDeletionWarning extends SubscriptionEmail
{
    public function __construct(
        public readonly string $practice,
        public readonly int $days,
        public readonly string $deletionOn,
        public readonly ?int $workspaceId = null,
    ) {}

    /**
     * @param  User  $notifiable
     */
    public function toMail(object $notifiable): MailMessage
    {
        $date = $this->date($this->deletionOn, $notifiable);
        $key = 'notifications.subscription.deletion_warning';

        return MailLook::forAstrologer($this->choosePlan((new MailMessage)
            ->subject(__("{$key}.subject", ['date' => $date]))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__("{$key}.line", ['practice' => $this->practice, 'date' => $date, 'days' => $this->days]))
            ->line(__("{$key}.then", ['days' => config('astrolabe.retention.practice_deletion_days')]))
            ->line(__("{$key}.keep"))));
    }

    protected function workspaceId(): ?int
    {
        return $this->workspaceId;
    }

    protected function stillTrue(Workspace $workspace): bool
    {
        return $workspace->subscription()->isReadOnly();
    }
}
