<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Plan;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Support\Subscription\CalculationMeter;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Settings → Plan & billing (docs/spec/07, "Settings → Billing"): the trial or plan as
 * `/me` has it, what the trial has used (the counts cost queries, so they are here and
 * not on every page), and the plans with their prices. Any member may read it; only the
 * owner manages the plan (`can_manage`). Buying comes with Freemius (B2).
 */
class SubscriptionController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $current, CalculationMeter $meter): JsonResponse
    {
        $workspace = $current->get();

        return response()->json(['data' => [
            'subscription' => $workspace->subscription()->toArray(),
            'usage' => [
                // Archived clients count against the trial's limit too (docs/spec/07).
                'clients' => Client::query()->count(),
                'calculations_today' => $meter->usedToday($workspace),
            ],
            'plans' => collect(Plan::cases())->map(fn (Plan $plan) => [
                'key' => $plan->value,
                'prices' => config("astrolabe.subscription.prices.{$plan->value}"),
            ])->all(),
            'currency' => config('astrolabe.subscription.currency'),
            'can_manage' => $current->roleOf($request->user()) === WorkspaceRole::Owner,
        ]]);
    }
}
