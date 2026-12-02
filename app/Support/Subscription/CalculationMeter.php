<?php

namespace App\Support\Subscription;

use App\Models\Workspace;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Counts engine runs against the trial's daily limit (docs/spec/07, "Trial").
 *
 * One per request (scoped). The services call charge() right before they start the
 * engine, so a cached chart costs nothing, and a request counts once however many
 * engine processes it starts. The dashboard's transit card is exempt.
 */
class CalculationMeter
{
    private bool $exempt = false;

    private bool $charged = false;

    public function __construct(private readonly CurrentWorkspace $current) {}

    /** This request's engine runs do not count (the dashboard). */
    public function exempt(): void
    {
        $this->exempt = true;
    }

    /** Count this request, or refuse it with 403 when today's runs are used up. */
    public function charge(): void
    {
        if ($this->exempt || $this->charged) {
            return;
        }

        $workspace = $this->current->get();
        $limit = $workspace?->subscription()->calculationLimit();

        if ($workspace === null || $limit === null) {
            return;
        }

        $day = $this->today($workspace);

        DB::transaction(function () use ($workspace, $day, $limit) {
            DB::table('workspace_calculation_days')->insertOrIgnore([
                'workspace_id' => $workspace->getKey(),
                'day' => $day,
                'calculations' => 0,
            ]);

            $row = DB::table('workspace_calculation_days')
                ->where('workspace_id', $workspace->getKey())
                ->where('day', $day)
                ->lockForUpdate()
                ->first();

            if ($row->calculations >= $limit) {
                throw SubscriptionRefusal::calculations($limit);
            }

            DB::table('workspace_calculation_days')->where('id', $row->id)->increment('calculations');
        });

        $this->charged = true;
    }

    /** Engine runs counted today for the practice. */
    public function usedToday(Workspace $workspace): int
    {
        return (int) DB::table('workspace_calculation_days')
            ->where('workspace_id', $workspace->getKey())
            ->where('day', $this->today($workspace))
            ->value('calculations');
    }

    /** The astrologer's calendar day (Settings → Regional), else the practice's. */
    private function today(Workspace $workspace): string
    {
        $zone = auth()->user()?->timezone ?: ($workspace->timezone ?: 'UTC');

        return CarbonImmutable::now($zone)->toDateString();
    }
}
