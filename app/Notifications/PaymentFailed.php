<?php

namespace App\Notifications;

use App\Enums\SubscriptionStatus;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Notifications\MailLook;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To the owner when a renewal was not paid (docs/spec/07, `past_due`): the plan keeps
 * working until the grace ends while Freemius tries the card again, and the button leads
 * to Plan & billing, where the card is changed. Once per failed spell (FreemiusSync marks
 * `payment_failed` in `subscription_notices`); Freemius sends its own email too.
 */
class PaymentFailed extends SubscriptionEmail
{
    public function __construct(
        public readonly string $practice,
        public readonly string $graceEndsAt,
        public readonly ?int $workspaceId = null,
    ) {}

    /**
     * @param  User  $notifiable
     */
    public function toMail(object $notifiable): MailMessage
    {
        $key = 'notifications.subscription.payment_failed';
        $date = $this->date($this->graceEndsAt, $notifiable);

        return MailLook::forAstrologer($this->choosePlan((new MailMessage)
            ->subject(__("{$key}.subject"))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__("{$key}.line", ['practice' => $this->practice]))
            ->line(__("{$key}.keeps", ['date' => $date])), "{$key}.action")
            ->line(__("{$key}.after")));
    }

    protected function workspaceId(): ?int
    {
        return $this->workspaceId;
    }

    /** Still unpaid: a payment that came through in between makes the email stale. */
    protected function stillTrue(Workspace $workspace): bool
    {
        return $workspace->subscription()->status() === SubscriptionStatus::PastDue;
    }
}
