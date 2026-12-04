<?php

namespace App\Http\Controllers\Api\V1;

use App\Astrology\Services\TransitService;
use App\Http\Controllers\Concerns\MakesChartPdf;
use App\Http\Controllers\Concerns\ShowsTransits;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Support\ChartPdf\ChartPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ClientTransitController extends Controller
{
    use MakesChartPdf, ShowsTransits;

    /** Transits to the client's natal chart; see ShowsTransits. */
    public function show(Request $request, Client $client, TransitService $transits): JsonResponse
    {
        Gate::authorize('view', $client);

        return $this->transitsFor($request, $client, $transits);
    }

    /** The same as a PDF (Professional); see ShowsTransits::transitsPdf(). */
    public function pdf(Request $request, Client $client, TransitService $transits, ChartPdf $pdf): Response
    {
        Gate::authorize('view', $client);

        return $this->transitsPdf($request, $client, $transits, $pdf);
    }
}
