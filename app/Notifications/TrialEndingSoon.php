<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Notifications\MailLook;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To the owner a few days before the trial ends (`trial_ending_notice_days`), once per
 * trial end: the day, and what happens without a plan (docs/spec/07, "Trial").
 */
class TrialEndingSoon extends SubscriptionEmail
{
    public function __construct(
        public readonly string $practice,
        public readonly string $endsAt,
        public readonly ?int $workspaceId = null,
    ) {}

    /**
     * @param  User  $notifiable
     */
    public function toMail(object $notifiable): MailMessage
    {
        $date = $this->date($this->endsAt, $notifiable);

        return MailLook::forAstrologer($this->choosePlan((new MailMessage)
            ->subject(__('notifications.subscription.trial_ending.subject', ['date' => $date]))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('notifications.subscription.trial_ending.line', ['practice' => $this->practice, 'date' => $date]))
            ->line(__('notifications.subscription.trial_ending.after')))
            ->line(__('notifications.subscription.trial_ending.no_card')));
    }

    protected function workspaceId(): ?int
    {
        return $this->workspaceId;
    }

    /** Still on the same trial: an extension moved the end, and a plan ended the trial. */
    protected function stillTrue(Workspace $workspace): bool
    {
        return $workspace->subscription()->isTrial() && $workspace->trial_ends_at?->toIso8601ZuluString() === $this->endsAt;
    }
}
