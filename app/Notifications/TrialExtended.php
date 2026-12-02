<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Notifications\MailLook;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To the owner when the operator extends the trial from the admin (docs/spec/07, "Trial"):
 * by how many days, the new last day, and — when the trial had already ended — that the
 * practice can be changed again. The operator's reason stays in the audit log: it is
 * their note, and good news needs no explanation.
 */
class TrialExtended extends SubscriptionEmail
{
    public function __construct(
        public readonly string $practice,
        public readonly int $days,
        public readonly string $endsAt,
        public readonly bool $reopened = false,
    ) {}

    /**
     * @param  User  $notifiable
     */
    public function toMail(object $notifiable): MailMessage
    {
        $date = $this->date($this->endsAt, $notifiable);
        $key = 'notifications.subscription.trial_extended';

        $message = (new MailMessage)
            ->subject(__("{$key}.subject", ['date' => $date]))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__("{$key}.line", ['practice' => $this->practice, 'days' => $this->days, 'date' => $date]));

        if ($this->reopened) {
            $message->line(__("{$key}.reopened"));
        }

        return MailLook::forAstrologer($this->choosePlan($message, "{$key}.action"));
    }
}
