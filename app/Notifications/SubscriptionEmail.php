<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An email to the owner about the trial or the plan (docs/spec/07, "Trial"). These are
 * in the "Always by email" group: no preference turns them off and they come even from
 * a read-only practice. Every text is the operator's to word (`notifications.subscription.*`).
 */
abstract class SubscriptionEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Queued after `subscriptions:sweep` claimed it: a practice that changed in between
     * (a plan chosen, the trial extended, the deletion scheduled) gets no stale email.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($this->workspaceId() === null) {
            return true;
        }

        $workspace = Workspace::query()->find($this->workspaceId());

        return $workspace !== null && ! $workspace->isPendingDeletion() && $this->stillTrue($workspace);
    }

    /** Whether what the email says still holds for the practice. */
    protected function stillTrue(Workspace $workspace): bool
    {
        return true;
    }

    protected function workspaceId(): ?int
    {
        return null;
    }

    /** A day on the owner's clock, written out ("December 16, 2026"). */
    protected function date(string $moment, object $notifiable): string
    {
        return CarbonImmutable::parse($moment)
            ->setTimezone(($notifiable instanceof User ? $notifiable->timezone : null) ?: 'UTC')
            ->locale(app()->getLocale())
            ->isoFormat('LL');
    }

    /** The button: Settings → Plan & billing in the app. */
    protected function choosePlan(MailMessage $message, string $key = 'notifications.subscription.action'): MailMessage
    {
        return $message->action(__($key), url('/settings/plan'));
    }
}
