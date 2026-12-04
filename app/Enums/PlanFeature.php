<?php

namespace App\Enums;

/**
 * What a plan or the trial may leave out (docs/spec/07). Everything else is in every plan.
 */
enum PlanFeature: string
{
    // Portal invitations, the portal itself, booking, client email and push.
    case Portal = 'portal';
    // Settings → Branding: what clients see.
    case Branding = 'branding';
    // A chart snapshot on a consultation.
    case ChartSnapshot = 'chart_snapshot';
    // A chart, its transits or a synastry as a PDF.
    case ChartPdf = 'chart_pdf';
}
