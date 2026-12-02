<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Legal\LegalDocument;
use App\Support\Legal\LegalDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * The Terms of Service, the Data Processing Agreement and the Privacy Policy
 * (Phase 8c), public. The website shows them from this API on its own pages
 * (`LegalDocuments::url()`), and the app links there. Each has one text, with
 * the date of its last change.
 */
class LegalDocumentController extends Controller
{
    /** The app's old address of a document (`/legal/terms`) → its page on the website. */
    public function website(string $document): RedirectResponse
    {
        return redirect()->away(LegalDocuments::url($document));
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => array_map(fn (LegalDocument $document) => $document->summaryArray(), LegalDocuments::inForce()),
        ]);
    }

    public function show(string $document): JsonResponse
    {
        $found = LegalDocuments::current($document);

        abort_if($found === null, 404);

        return response()->json(['data' => $found->summaryArray() + $found->render()]);
    }
}
