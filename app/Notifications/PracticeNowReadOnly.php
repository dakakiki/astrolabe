<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Notifications\MailLook;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To the owner on the day the trial or a paid plan ends without a new one: the practice
 * is read-only now, what still works, and the day its deletion is scheduled without a
 * plan (docs/spec/07, "Trial" and "Subscription status i pristup").
 */
class PracticeNowReadOnly extends SubscriptionEmail
{
    public const TRIAL = 'trial';

    public const PLAN = 'plan';

    public function __construct(
        public readonly string $practice,
        public readonly string $kind,
        public readonly string $deletionOn,
        public readonly ?int $workspaceId = null,
    ) {}

    /**
     * @param  User  $notifiable
     */
    public function toMail(object $notifiable): MailMessage
    {
        $key = 'notifications.subscription.read_only';

        return MailLook::forAstrologer($this->choosePlan((new MailMessage)
            ->subject(__("{$key}.{$this->kind}.subject"))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__("{$key}.{$this->kind}.line", ['practice' => $this->practice]))
            ->line(__("{$key}.what")))
            ->line(__("{$key}.kept", ['date' => $this->date($this->deletionOn, $notifiable)])));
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
