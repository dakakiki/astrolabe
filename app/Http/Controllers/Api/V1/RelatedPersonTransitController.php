<?php

namespace App\Http\Controllers\Api\V1;

use App\Astrology\Services\TransitService;
use App\Http\Controllers\Concerns\MakesChartPdf;
use App\Http\Controllers\Concerns\ShowsTransits;
use App\Http\Controllers\Controller;
use App\Models\RelatedPerson;
use App\Support\ChartPdf\ChartPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class RelatedPersonTransitController extends Controller
{
    use MakesChartPdf, ShowsTransits;

    /** Transits to the related person's natal chart; see ShowsTransits. */
    public function show(Request $request, RelatedPerson $relatedPerson, TransitService $transits): JsonResponse
    {
        Gate::authorize('view', $relatedPerson);

        return $this->transitsFor($request, $relatedPerson, $transits);
    }

    /** The same as a PDF (Professional); see ShowsTransits::transitsPdf(). */
    public function pdf(Request $request, RelatedPerson $relatedPerson, TransitService $transits, ChartPdf $pdf): Response
    {
        Gate::authorize('view', $relatedPerson);

        return $this->transitsPdf($request, $relatedPerson, $transits, $pdf);
    }
}
