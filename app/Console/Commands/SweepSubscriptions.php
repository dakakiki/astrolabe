<?php

namespace App\Console\Commands;

use App\Actions\Workspaces\SchedulePracticeDeletion;
use App\Enums\AuditEvent;
use App\Enums\MembershipStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\WorkspaceRole;
use App\Models\Workspace;
use App\Notifications\PracticeDeletionWarning;
use App\Notifications\PracticeNowReadOnly;
use App\Notifications\TrialEndingSoon;
use App\Support\Audit\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;

/**
 * Moves trials and plans along their dates (docs/spec/07, "Trial" and "Subscription
 * status i pristup"); hourly from the scheduler. Practices scheduled for deletion are
 * left alone. In order:
 *
 * 1. a trial, a grace after a failed payment or a cancelled period that is over is stored
 *    as `expired` from that moment (`expired_at`), the owner is told the practice is
 *    read-only, and the system audits it — the app already treated it so from the date
 *    (Subscription::status()), this makes the SQL scopes and the emails follow;
 * 2. the owner of a trial ending within `trial_ending_notice_days` is told the day;
 * 3. the owner of a read-only practice is warned `deletion_warning_days` before its
 *    deletion is scheduled;
 * 4. a practice read-only for `read_only_days` is scheduled for deletion (8b's 30 days).
 *
 * Each email is claimed first with one conditional update that writes it into
 * `subscription_notices`, so a doubled or overlapping run sends nothing twice; the
 * extension (and later a paid plan) empties the list, so the next trial end is told again.
 */
class SweepSubscriptions extends Command
{
    protected $signature = 'subscriptions:sweep';

    protected $description = 'Make ended trials and plans read-only, send their emails and schedule long-unpaid practices for deletion';

    public function handle(CurrentWorkspace $current, SchedulePracticeDeletion $scheduleDeletion): int
    {
        $now = CarbonImmutable::now();

        $counts = [
            'read-only' => $this->expire($now, $current),
            'trial ending' => $this->trialsEnding($now),
            'deletion warnings' => $this->deletionWarnings($now),
            'deletions scheduled' => $this->scheduleDeletions($now, $current, $scheduleDeletion),
        ];

        $this->info(collect($counts)->map(fn (int $count, string $what) => "{$what}: {$count}")->implode(', '));

        return self::SUCCESS;
    }

    private function expire(CarbonImmutable $now, CurrentWorkspace $current): int
    {
        $done = 0;

        $this->open()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('subscription_status', SubscriptionStatus::Trialing->value)->where('trial_ends_at', '<=', $now))
                ->orWhere(fn (Builder $query) => $query->where('subscription_status', SubscriptionStatus::PastDue->value)->where('grace_ends_at', '<=', $now))
                ->orWhere(fn (Builder $query) => $query->where('subscription_status', SubscriptionStatus::Cancelled->value)->where('current_period_ends_at', '<=', $now))
                // Marked expired without a day (by hand; a refund in B2): the read-only days
                // would never start counting, so they start now.
                ->orWhere(fn (Builder $query) => $query->where('subscription_status', SubscriptionStatus::Expired->value)->whereNull('expired_at')))
            ->lazyById(100)
            ->each(function (Workspace $workspace) use ($now, $current, &$done) {
                $from = $workspace->subscription_status;
                $since = $workspace->subscription()->endsAt() ?? $now;
                $tell = ! isset($workspace->subscription_notices['read_only']);

                $claimed = DB::table('workspaces')
                    ->where('id', $workspace->getKey())
                    ->whereNull('deletes_at')
                    ->where('subscription_status', $from->value)
                    ->when($from === SubscriptionStatus::Expired, fn ($query) => $query->whereNull('expired_at'))
                    ->update([
                        'subscription_status' => SubscriptionStatus::Expired->value,
                        'expired_at' => $since,
                        'subscription_notices' => json_encode([...($workspace->subscription_notices ?? []), 'read_only' => $now->toIso8601ZuluString()]),
                        'updated_at' => $now,
                    ]);

                if ($claimed !== 1) {
                    return;
                }

                $workspace->refresh();
                $done++;

                $current->run($workspace, fn () => Audit::system(AuditEvent::SubscriptionExpired, $workspace, [
                    'from' => $from->value,
                    'plan' => $workspace->plan?->value,
                ]));

                if ($tell) {
                    $this->tellOwners($workspace, new PracticeNowReadOnly(
                        $workspace->name,
                        $workspace->plan === null ? PracticeNowReadOnly::TRIAL : PracticeNowReadOnly::PLAN,
                        $workspace->subscription()->deletionScheduledOn()->toIso8601ZuluString(),
                        (int) $workspace->getKey(),
                    ));
                }
            });

        return $done;
    }

    private function trialsEnding(CarbonImmutable $now): int
    {
        $done = 0;

        $this->open()
            ->where('subscription_status', SubscriptionStatus::Trialing->value)
            ->where('trial_ends_at', '>', $now)
            ->where('trial_ends_at', '<=', $now->addDays((int) config('astrolabe.subscription.trial_ending_notice_days')))
            ->whereJsonDoesntContainKey('subscription_notices->trial_ending')
            ->lazyById(100)
            ->each(function (Workspace $workspace) use ($now, &$done) {
                if (! $this->claim($workspace, ['trial_ending'], $now, 'trial_ends_at')) {
                    return;
                }

                $done++;
                $this->tellOwners($workspace, new TrialEndingSoon(
                    $workspace->name,
                    $workspace->trial_ends_at->toIso8601ZuluString(),
                    (int) $workspace->getKey(),
                ));
            });

        return $done;
    }

    private function deletionWarnings(CarbonImmutable $now): int
    {
        $warnings = collect(config('astrolabe.subscription.deletion_warning_days'))->map(fn ($days) => (int) $days)->sort()->values();
        $readOnly = (int) config('astrolabe.subscription.read_only_days');
        $done = 0;

        $this->open()
            ->where('subscription_status', SubscriptionStatus::Expired->value)
            // The deletion is within the widest warning and still ahead (step 4 takes the rest).
            ->where('expired_at', '<=', $now->addDays($warnings->max())->subDays($readOnly))
            ->where('expired_at', '>', $now->subDays($readOnly))
            ->lazyById(100)
            ->each(function (Workspace $workspace) use ($now, $warnings, &$done) {
                $on = $workspace->subscription()->deletionScheduledOn();
                $due = $warnings->first(fn (int $days) => $on->lessThanOrEqualTo($now->addDays($days)));
                $notices = $workspace->subscription_notices ?? [];

                if ($due === null || isset($notices["deletion_{$due}"])) {
                    return;
                }

                // Found late (the schedule was down, or expired_at came from the past): only
                // the nearest warning goes, and the earlier ones are marked as needless.
                $keys = $warnings->filter(fn (int $days) => $days >= $due)
                    ->map(fn (int $days) => "deletion_{$days}")
                    ->reject(fn (string $key) => isset($notices[$key]))
                    ->values()
                    ->all();

                if (! $this->claim($workspace, $keys, $now, 'expired_at')) {
                    return;
                }

                $done++;
                $this->tellOwners($workspace, new PracticeDeletionWarning(
                    $workspace->name,
                    max(1, (int) ceil($now->diffInSeconds($on) / 86400)),
                    $on->toIso8601ZuluString(),
                    (int) $workspace->getKey(),
                ));
            });

        return $done;
    }

    private function scheduleDeletions(CarbonImmutable $now, CurrentWorkspace $current, SchedulePracticeDeletion $scheduleDeletion): int
    {
        $done = 0;

        $this->open()
            ->where('subscription_status', SubscriptionStatus::Expired->value)
            ->where('expired_at', '<=', $now->subDays((int) config('astrolabe.subscription.read_only_days')))
            ->lazyById(100)
            ->each(function (Workspace $workspace) use ($current, $scheduleDeletion, &$done) {
                if ($current->run($workspace, fn () => $scheduleDeletion->handle($workspace, null))) {
                    $done++;
                }
            });

        return $done;
    }

    /** Practices not scheduled for deletion: those are closed and their own emails are sent. */
    private function open(): Builder
    {
        return Workspace::query()->whereNull('deletes_at');
    }

    /**
     * Marks the emails as sent before they go, with one conditional update: only while the
     * first is still unsent and the practice is as it was read (status and the day the
     * email is about), so a second run, or an extension in between, sends nothing.
     *
     * @param  list<string>  $keys
     */
    private function claim(Workspace $workspace, array $keys, CarbonImmutable $now, string $about): bool
    {
        $notices = $workspace->subscription_notices ?? [];

        foreach ($keys as $key) {
            $notices[$key] = $now->toIso8601ZuluString();
        }

        return DB::table('workspaces')
            ->where('id', $workspace->getKey())
            ->whereNull('deletes_at')
            ->where('subscription_status', $workspace->subscription_status->value)
            ->where($about, $workspace->getRawOriginal($about))
            ->whereJsonDoesntContainKey("subscription_notices->{$keys[0]}")
            ->update(['subscription_notices' => json_encode($notices), 'updated_at' => $now]) === 1;
    }

    /**
     * The owner hears about the trial and the plan, by email whatever their settings. Only
     * a confirmed address: one nobody confirmed may not be the owner's.
     */
    private function tellOwners(Workspace $workspace, Notification $notification): void
    {
        $workspace->users()
            ->wherePivot('role', WorkspaceRole::Owner->value)
            ->wherePivot('status', MembershipStatus::Active->value)
            ->whereNotNull('users.email_verified_at')
            ->get()
            ->each->notify($notification);
    }
}
