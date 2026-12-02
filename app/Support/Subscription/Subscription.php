<?php

namespace App\Support\Subscription;

use App\Enums\Plan;
use App\Enums\PlanFeature;
use App\Enums\SubscriptionStatus;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

/**
 * What a practice's subscription allows right now (docs/spec/07, B1).
 *
 * The status is read through the dates, so a trial that ended a minute ago is
 * read-only before `subscriptions:sweep` stores it. Nothing here queries.
 */
final class Subscription
{
    private function __construct(
        private readonly Workspace $workspace,
        private readonly CarbonImmutable $now,
    ) {}

    public static function for(Workspace $workspace, ?CarbonImmutable $now = null): self
    {
        return new self($workspace, $now ?? CarbonImmutable::now());
    }

    public function storedStatus(): SubscriptionStatus
    {
        return $this->workspace->subscription_status ?? SubscriptionStatus::Trialing;
    }

    /** The status with the dates applied: a trial or period that is over is Expired. */
    public function status(): SubscriptionStatus
    {
        $ends = $this->endsAt();

        return $ends !== null && $ends->lessThanOrEqualTo($this->now) ? SubscriptionStatus::Expired : $this->storedStatus();
    }

    /**
     * When the current state stops working: the trial's end, the end of the grace after
     * a failed payment, or the end of a cancelled period. Null for an active plan.
     */
    public function endsAt(): ?CarbonImmutable
    {
        return match ($this->storedStatus()) {
            SubscriptionStatus::Trialing => $this->workspace->trial_ends_at,
            SubscriptionStatus::PastDue => $this->workspace->grace_ends_at,
            SubscriptionStatus::Cancelled => $this->workspace->current_period_ends_at,
            default => null,
        };
    }

    public function plan(): ?Plan
    {
        return $this->workspace->plan;
    }

    public function isTrial(): bool
    {
        return $this->status() === SubscriptionStatus::Trialing;
    }

    public function isReadOnly(): bool
    {
        return $this->status() === SubscriptionStatus::Expired;
    }

    /** Since when the practice is read-only (null while it is not). */
    public function readOnlySince(): ?CarbonImmutable
    {
        if (! $this->isReadOnly()) {
            return null;
        }

        return $this->workspace->expired_at ?? $this->endsAt() ?? $this->now;
    }

    /** The day its deletion is scheduled, if no plan is chosen by then (read-only for 90 days). */
    public function deletionScheduledOn(): ?CarbonImmutable
    {
        return $this->readOnlySince()?->addDays((int) config('astrolabe.subscription.read_only_days'));
    }

    public function allows(PlanFeature $feature): bool
    {
        if ($this->isReadOnly()) {
            return false;
        }

        if ($this->isTrial()) {
            return $feature === PlanFeature::Branding;
        }

        return match ($this->plan()) {
            Plan::Professional => true,
            Plan::Solo => $feature === PlanFeature::ChartSnapshot,
            null => false,
        };
    }

    /** Clients a practice may have, archived ones included (null = no limit). */
    public function clientLimit(): ?int
    {
        return $this->isTrial() ? (int) config('astrolabe.subscription.trial_clients') : null;
    }

    /** Engine runs a day (null = no limit). */
    public function calculationLimit(): ?int
    {
        return $this->isTrial() ? (int) config('astrolabe.subscription.trial_calculations') : null;
    }

    /** Whole days left in the trial, rounded up (1 on its last day); null outside the trial. */
    public function trialDaysLeft(): ?int
    {
        $ends = $this->workspace->trial_ends_at;

        if (! $this->isTrial() || $ends === null) {
            return null;
        }

        return max(1, (int) ceil($this->now->diffInSeconds($ends) / 86400));
    }

    /** What the SPA needs on every page; usage counts cost queries and come from GET /subscription. */
    public function toArray(): array
    {
        return [
            'status' => $this->status()->value,
            'plan' => $this->plan()?->value,
            'read_only' => $this->isReadOnly(),
            'trial_ends_at' => $this->workspace->trial_ends_at?->toIso8601ZuluString(),
            'trial_days_left' => $this->trialDaysLeft(),
            'grace_ends_at' => $this->storedStatus() === SubscriptionStatus::PastDue
                ? $this->workspace->grace_ends_at?->toIso8601ZuluString() : null,
            'period_ends_at' => $this->workspace->current_period_ends_at?->toIso8601ZuluString(),
            'read_only_since' => $this->readOnlySince()?->toIso8601ZuluString(),
            'deletion_on' => $this->deletionScheduledOn()?->toIso8601ZuluString(),
            'limits' => [
                'clients' => $this->clientLimit(),
                'calculations' => $this->calculationLimit(),
            ],
            'features' => collect(PlanFeature::cases())
                ->mapWithKeys(fn (PlanFeature $feature) => [$feature->value => $this->allows($feature)])
                ->all(),
        ];
    }
}
