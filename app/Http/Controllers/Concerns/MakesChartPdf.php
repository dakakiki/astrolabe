<?php

namespace App\Http\Controllers\Concerns;

use App\Astrology\Exceptions\EphemerisException;
use App\Astrology\Exceptions\IncompleteBirthData;
use App\Enums\PlanFeature;
use App\Support\Subscription\SubscriptionRefusal;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Download PDF" beside a chart, its transits and a synastry (App\Support\ChartPdf\ChartPdf):
 * the same calculation as the page, handed to dompdf instead of returned as JSON.
 */
trait MakesChartPdf
{
    /**
     * Chart PDFs come with the Professional plan (docs/spec/07): not in Solo, the trial or a
     * read-only practice. Refused before the engine runs.
     */
    protected function ensureChartPdf(): void
    {
        if (! app(CurrentWorkspace::class)->get()->subscription()->allows(PlanFeature::ChartPdf)) {
            throw SubscriptionRefusal::feature(PlanFeature::ChartPdf);
        }
    }

    /**
     * The PDF `$make` builds, or why there is none: incomplete birth data is a 422 (the page
     * offers the button only for a ready chart, so this is a race), an engine failure a 503
     * that leaves the rest of the app working.
     *
     * @param  callable(): Response  $make
     */
    protected function chartPdf(Model $subject, callable $make): Response
    {
        try {
            return $make();
        } catch (IncompleteBirthData $incomplete) {
            return response()->json([
                'message' => __('pdf.incomplete'),
                'missing' => $incomplete->missing,
            ], 422);
        } catch (EphemerisException $failure) {
            Log::error('Chart PDF calculation failed', [
                'subject' => $subject->getMorphClass(),
                'id' => $subject->getKey(),
                'error' => $failure->getMessage(),
            ]);

            return response()->json(['message' => __('charts.unavailable')], 503);
        }
    }
}
