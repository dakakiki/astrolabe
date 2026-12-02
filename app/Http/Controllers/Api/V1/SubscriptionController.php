<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Plan;
use App\Http\Controllers\Controller;
use App\Models\SubscriptionPayment;
use App\Support\Freemius\BillingRefusal;
use App\Support\Freemius\Freemius;
use App\Support\Freemius\FreemiusApi;
use App\Support\Freemius\FreemiusException;
use App\Support\Freemius\FreemiusPurchases;
use App\Support\Freemius\FreemiusSignature;
use App\Support\Freemius\FreemiusSync;
use App\Support\Subscription\SubscriptionOverview;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Settings → Plan & billing (docs/spec/07, "Settings → Billing" and B2). Any member reads
 * the plan; the owner buys, claims, refreshes, opens the Customer Portal and downloads
 * invoices. All of it stays open while the practice is read-only or closing, so it can
 * always be paid for (routes/api.php keeps it outside the practice group).
 *
 * Freemius does the paying: the SPA opens its checkout with the options from `checkout`,
 * and the license it reports back is checked at Freemius before it counts (`purchases`).
 */
class SubscriptionController extends Controller
{
    public function show(Request $request, CurrentWorkspace $current, SubscriptionOverview $overview): JsonResponse
    {
        return response()->json(['data' => $overview->for($current->get(), $request->user())]);
    }

    /**
     * The options for Freemius' checkout overlay (`FS.Checkout`), for one plan and cycle.
     * The buyer's address is the owner's and cannot be changed in the overlay: that is how
     * the purchase is matched to the practice. A practice that already pays changes its
     * plan in the Customer Portal (409).
     */
    public function checkout(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $workspace = $current->get();
        Gate::authorize('manageSubscription', $workspace);

        $valid = $request->validate([
            'plan' => ['required', Rule::enum(Plan::class)],
            'cycle' => ['required', Rule::in(['monthly', 'annual'])],
        ]);

        if (! Freemius::configured()) {
            throw FreemiusException::notConfigured();
        }

        if (FreemiusSync::runsOnLicense($workspace)) {
            throw BillingRefusal::because(BillingRefusal::SUBSCRIPTION_ACTIVE);
        }

        $user = $request->user();
        $first = Str::before(trim($user->name), ' ');

        return response()->json(['data' => [
            'product_id' => Freemius::productId(),
            // Public by design: FS.Checkout takes it next to the product id.
            'public_key' => (string) config('astrolabe.freemius.public_key'),
            'plan_id' => Freemius::planId(Plan::from($valid['plan'])),
            'billing_cycle' => $valid['cycle'],
            'currency' => 'eur',
            'user_email' => $user->email,
            'user_firstname' => $first,
            'user_lastname' => trim(Str::after(trim($user->name), $first)),
            'readonly_user' => true,
            // Test purchases only while the server is in sandbox mode; never in production.
            'sandbox' => Freemius::sandbox() ? FreemiusSignature::sandboxToken(now()->getTimestamp()) : null,
        ]]);
    }

    /** The overlay's purchase, checked at Freemius and made the practice's plan. */
    public function purchase(Request $request, CurrentWorkspace $current, FreemiusPurchases $purchases, SubscriptionOverview $overview): JsonResponse
    {
        $workspace = $current->get();
        Gate::authorize('manageSubscription', $workspace);

        $valid = $request->validate(['license_id' => ['required', 'integer', 'min:1']]);

        $purchases->fromCheckout($workspace, $request->user(), (int) $valid['license_id']);

        return $this->overview($request, $current, $overview);
    }

    /**
     * A purchase made on the website, claimed from the page Freemius sent the buyer to: the
     * URL as the browser had it, with Freemius' signature (docs/spec/07, "preuzimanje kupovine").
     */
    public function claim(Request $request, CurrentWorkspace $current, FreemiusPurchases $purchases, SubscriptionOverview $overview): JsonResponse
    {
        $workspace = $current->get();
        Gate::authorize('manageSubscription', $workspace);

        $valid = $request->validate(['url' => ['required', 'string', 'max:4000']]);

        $purchases->fromRedirect($workspace, $valid['url']);

        return $this->overview($request, $current, $overview);
    }

    /** "Refresh": asks Freemius about the practice's license again. */
    public function sync(Request $request, CurrentWorkspace $current, FreemiusSync $sync, SubscriptionOverview $overview): JsonResponse
    {
        $workspace = $current->get();
        Gate::authorize('manageSubscription', $workspace);

        if ($workspace->freemius_license_id === null) {
            throw BillingRefusal::because(BillingRefusal::NO_LICENSE);
        }

        $sync->license($workspace->freemius_license_id);

        return $this->overview($request, $current, $overview);
    }

    /**
     * A sign-in link to Freemius' Customer Portal (card, plan, cancelling, invoices), valid
     * for five minutes, opening at the section asked for.
     */
    public function portal(Request $request, CurrentWorkspace $current, FreemiusApi $api): JsonResponse
    {
        $workspace = $current->get();
        Gate::authorize('manageSubscription', $workspace);

        $valid = $request->validate(['section' => ['required', Rule::in(['subscriptions', 'payments', 'profile'])]]);

        if ($workspace->freemius_user_id === null) {
            throw BillingRefusal::because(BillingRefusal::NO_CUSTOMER);
        }

        $url = $api->portalLink($workspace->freemius_user_id, '/store/'.Freemius::storeId().'/'.$valid['section']);

        return response()->json(['data' => ['url' => $url]]);
    }

    /** A payment's invoice, fetched from Freemius (the API token never reaches the browser). */
    public function invoice(CurrentWorkspace $current, FreemiusApi $api, SubscriptionPayment $payment): Response
    {
        Gate::authorize('manageSubscription', $current->get());
        abort_unless($payment->hasInvoice(), 404);

        $pdf = $api->invoicePdf($payment->freemius_payment_id);

        if (! str_starts_with($pdf, '%PDF')) {
            throw new FreemiusException('Freemius answered the invoice without a PDF.');
        }

        $name = 'astrolabe-invoice-'.$payment->paid_at->format('Y-m-d').'-'.$payment->freemius_payment_id.'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function overview(Request $request, CurrentWorkspace $current, SubscriptionOverview $overview): JsonResponse
    {
        // The practice as the step left it, not as the middleware read it before.
        $workspace = $current->get()->refresh();

        return response()->json(['data' => $overview->for($workspace, $request->user())]);
    }
}
