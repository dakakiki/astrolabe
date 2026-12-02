<?php

namespace App\Support\Subscription;

use App\Enums\ClientStatus;
use App\Enums\Plan;
use App\Enums\PortalAccessStatus;
use App\Enums\WorkspaceRole;
use App\Models\Client;
use App\Models\PortalAccess;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Freemius\Freemius;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;

/**
 * What Settings → Plan & billing shows (docs/spec/07, "Settings → Billing"): the trial or
 * plan as `/me` has it, what the trial has used (the counts cost queries, so they are here
 * and not on every page), the plans with their prices, the billing cycle, whether Freemius
 * knows the practice, and the payments (the owner's to see; members see the plan only).
 * `GET /subscription` answers with it, and so does every billing step that changes it.
 */
final class SubscriptionOverview
{
    /** Payments listed, newest first. */
    public const PAYMENTS = 24;

    public function __construct(
        private readonly CurrentWorkspace $current,
        private readonly CalculationMeter $meter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Workspace $workspace, User $viewer): array
    {
        $owner = $this->current->roleOf($viewer) === WorkspaceRole::Owner;

        return [
            'subscription' => $workspace->subscription()->toArray(),
            'usage' => [
                // Archived clients count against the trial's limit too (docs/spec/07).
                'clients' => Client::query()->count(),
                'calculations_today' => $this->meter->usedToday($workspace),
                // Clients who can use the portal now: what moving to Solo would pause (docs/spec/07).
                'portal_clients' => PortalAccess::query()
                    ->where('status', PortalAccessStatus::Active->value)
                    ->whereHas('client', fn (Builder $client) => $client->where('status', '!=', ClientStatus::Archived->value))
                    ->count(),
            ],
            'plans' => collect(Plan::cases())->map(fn (Plan $plan) => [
                'key' => $plan->value,
                'prices' => config("astrolabe.subscription.prices.{$plan->value}"),
            ])->all(),
            'currency' => config('astrolabe.subscription.currency'),
            'can_manage' => $owner,
            'billing_cycle' => $workspace->billing_cycle,
            'freemius' => [
                'linked' => $workspace->freemius_license_id !== null,
                'sandbox' => Freemius::sandbox(),
            ],
            'payments' => $owner ? $this->payments() : [],
        ];
    }

    /**
     * Amounts are what the buyer paid, VAT included, in the currency's units (Freemius'
     * own decimals; nothing else in the app handles them).
     *
     * @return list<array<string, mixed>>
     */
    private function payments(): array
    {
        return SubscriptionPayment::query()
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->limit(self::PAYMENTS)
            ->get()
            ->map(fn (SubscriptionPayment $payment) => [
                'id' => $payment->getKey(),
                'type' => $payment->type,
                'amount' => round($payment->totalCents() / 100, 2),
                'currency' => $payment->currency,
                'plan' => $payment->plan,
                'billing_cycle' => $payment->billing_cycle,
                'paid_at' => $payment->paid_at->toIso8601ZuluString(),
                'has_invoice' => $payment->hasInvoice(),
            ])
            ->values()
            ->all();
    }
}
