<?php

namespace App\Http\Controllers\Api\V1;

use App\Astrology\Services\ChartService;
use App\Http\Controllers\Concerns\MakesChartPdf;
use App\Http\Controllers\Concerns\ShowsNatalChart;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Support\ChartPdf\ChartPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ClientChartController extends Controller
{
    use MakesChartPdf, ShowsNatalChart;

    /** The client's natal chart; see ShowsNatalChart. */
    public function show(Request $request, Client $client, ChartService $charts): JsonResponse
    {
        Gate::authorize('view', $client);

        return $this->natalChart($request, $client, $charts);
    }

    /** The same as a PDF (Professional); see ShowsNatalChart::natalChartPdf(). */
    public function pdf(Request $request, Client $client, ChartService $charts, ChartPdf $pdf): Response
    {
        Gate::authorize('view', $client);

        return $this->natalChartPdf($request, $client, $charts, $pdf);
    }
}
