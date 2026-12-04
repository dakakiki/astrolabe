<?php

use App\Http\Controllers\Api\V1\Admin\AdminAccountHelpController;
use App\Http\Controllers\Api\V1\Admin\AdminAnnouncementController;
use App\Http\Controllers\Api\V1\Admin\AdminAstrologerController;
use App\Http\Controllers\Api\V1\Admin\AdminAuditLogController;
use App\Http\Controllers\Api\V1\Admin\AdminDataRequestController;
use App\Http\Controllers\Api\V1\Admin\AdminFeedbackController;
use App\Http\Controllers\Api\V1\Admin\AdminInvitationController;
use App\Http\Controllers\Api\V1\Admin\AdminNotificationController;
use App\Http\Controllers\Api\V1\Admin\AdminSystemController;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\AppNotificationController;
use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AstrologyMethodController;
use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\AvailabilityController;
use App\Http\Controllers\Api\V1\BookingPolicyController;
use App\Http\Controllers\Api\V1\ClientArchiveController;
use App\Http\Controllers\Api\V1\ClientBirthDetailsController;
use App\Http\Controllers\Api\V1\ClientChartController;
use App\Http\Controllers\Api\V1\ClientController;
use App\Http\Controllers\Api\V1\ClientPortalController;
use App\Http\Controllers\Api\V1\ClientRelationshipController;
use App\Http\Controllers\Api\V1\ClientSynastryController;
use App\Http\Controllers\Api\V1\ClientTimelineController;
use App\Http\Controllers\Api\V1\ClientTransitController;
use App\Http\Controllers\Api\V1\ConsultationChartController;
use App\Http\Controllers\Api\V1\ConsultationController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\FeedbackController;
use App\Http\Controllers\Api\V1\FreemiusWebhookController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LegalDocumentController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NoteController;
use App\Http\Controllers\Api\V1\NotificationPreferencesController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PlaceController;
use App\Http\Controllers\Api\V1\ReferenceDataController;
use App\Http\Controllers\Api\V1\RelatedPersonChartController;
use App\Http\Controllers\Api\V1\RelatedPersonController;
use App\Http\Controllers\Api\V1\RelatedPersonConversionController;
use App\Http\Controllers\Api\V1\RelatedPersonTransitController;
use App\Http\Controllers\Api\V1\ServiceController;
use App\Http\Controllers\Api\V1\SkyController;
use App\Http\Controllers\Api\V1\StatusController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\TagController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\WorkspaceAstrologyMethodController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use App\Http\Controllers\Api\V1\WorkspaceDeletionController;
use App\Http\Controllers\Api\V1\WorkspaceExportController;
use App\Http\Controllers\Api\V1\WorkspaceLogoController;
use Illuminate\Support\Facades\Route;

/*
| All endpoints are versioned under /api/v1 — see docs/api-conventions.md.
| Authentication endpoints (login, register, password reset, email
| verification, profile and password updates) are registered by Fortify
| under /api/v1/auth — see config/fortify.php.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/status', StatusController::class)->name('status');
    // For an uptime monitor: 200 or 503, one yes/no per part (Phase 8a).
    Route::get('/health', HealthController::class)->middleware('throttle:30,1')->name('health');

    // Terms of Service, Data Processing Agreement, Privacy Policy (Phase 8c): public, every version.
    Route::get('/legal', [LegalDocumentController::class, 'index'])->middleware('throttle:60,1')->name('legal.index');
    Route::get('/legal/{document}', [LegalDocumentController::class, 'show'])
        ->whereIn('document', array_keys(config('astrolabe.legal.documents')))
        ->middleware('throttle:60,1')
        ->name('legal.show');

    // Freemius' webhooks (docs/spec/07, B2): no session or sign-in — the signature over the
    // body is the proof (FreemiusWebhookController).
    Route::post('/freemius/webhook', FreemiusWebhookController::class)
        ->middleware('throttle:120,1')
        ->name('freemius.webhook');

    // Reachable before the email address is verified, and by the admin, who has no practice.
    Route::get('/me', MeController::class)->middleware(['auth:sanctum', 'workspace:optional'])->name('me');

    // The operator's admin (Phase 8c): no practice, two-factor sign-in, everything audited.
    Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'verified', 'admin'])->group(function () {
        Route::get('/astrologers', [AdminAstrologerController::class, 'index'])->name('astrologers.index');
        Route::get('/astrologers/{user}', [AdminAstrologerController::class, 'show'])->name('astrologers.show');

        // Account help: each asks for the password again and a reason, and tells the astrologer.
        Route::middleware(['password.confirm:,'.config('astrolabe.admin.confirm_seconds'), 'throttle:20,1'])->group(function () {
            Route::post('/astrologers/{user}/two-factor-reset', [AdminAccountHelpController::class, 'resetTwoFactor'])
                ->name('astrologers.two-factor-reset');
            Route::post('/astrologers/{user}/verification', [AdminAccountHelpController::class, 'resendVerification'])
                ->name('astrologers.verification');
            Route::post('/astrologers/{user}/suspension', [AdminAccountHelpController::class, 'suspend'])
                ->name('astrologers.suspend');
            Route::delete('/astrologers/{user}/suspension', [AdminAccountHelpController::class, 'restore'])
                ->name('astrologers.restore');
            // 7 or 14 more days of a trial (docs/spec/07, "Trial").
            Route::post('/astrologers/{user}/trial-extension', [AdminAccountHelpController::class, 'extendTrial'])
                ->name('astrologers.trial-extension');
        });

        Route::get('/audit-logs', AdminAuditLogController::class)->name('audit-logs.index');

        Route::get('/invitations', [AdminInvitationController::class, 'index'])->name('invitations.index');
        Route::post('/invitations', [AdminInvitationController::class, 'store'])
            ->middleware('throttle:30,60')
            ->name('invitations.store');
        Route::delete('/invitations/{invitation}', [AdminInvitationController::class, 'destroy'])->name('invitations.destroy');

        Route::get('/system', [AdminSystemController::class, 'show'])->name('system.show');
        Route::post('/failed-jobs/{uuid}/retry', [AdminSystemController::class, 'retry'])->name('failed-jobs.retry');
        Route::delete('/failed-jobs/{uuid}', [AdminSystemController::class, 'forget'])->name('failed-jobs.forget');

        // The wording of every notification (docs/spec/09, "Obaveštenja — tekstovi").
        Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/{notification}', [AdminNotificationController::class, 'show'])
            ->where('notification', '[a-z_.]+')
            ->name('notifications.show');
        Route::post('/notifications/{notification}/preview', [AdminNotificationController::class, 'preview'])
            ->where('notification', '[a-z_.]+')
            ->middleware('throttle:120,1')
            ->name('notifications.preview');
        Route::put('/notifications/{notification}', [AdminNotificationController::class, 'update'])
            ->where('notification', '[a-z_.]+')
            ->name('notifications.update');

        // Announcements: a banner for every astrologer in the app, for a time.
        Route::get('/announcements', [AdminAnnouncementController::class, 'index'])->name('announcements.index');
        Route::post('/announcements', [AdminAnnouncementController::class, 'store'])
            ->middleware('throttle:30,60')
            ->name('announcements.store');
        Route::put('/announcements/{announcement}', [AdminAnnouncementController::class, 'update'])->name('announcements.update');
        Route::delete('/announcements/{announcement}', [AdminAnnouncementController::class, 'destroy'])->name('announcements.destroy');

        // Deletions & exports: practices scheduled for deletion, read-only ones, exports.
        Route::get('/data-requests', [AdminDataRequestController::class, 'show'])->name('data-requests.show');

        Route::get('/feedback', [AdminFeedbackController::class, 'index'])->name('feedback.index');
        Route::patch('/feedback/{feedback}', [AdminFeedbackController::class, 'update'])->name('feedback.update');
    });

    Route::middleware(['auth:sanctum', 'workspace'])->group(function () {
        Route::middleware('verified')->group(function () {
            // Open while the practice is scheduled for deletion; everything in the
            // "practice.active" group below is closed then (EnsurePracticeIsActive).
            Route::get('/reference-data', ReferenceDataController::class)->name('reference-data');
            Route::get('/workspace', [WorkspaceController::class, 'show'])->name('workspace.show');

            // The operator's announcements as banners (Admin → Announcements). Closing one is the
            // person's own, so both stay open while the practice is read-only or closing.
            Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
            Route::post('/announcements/{announcement}/dismissal', [AnnouncementController::class, 'dismiss'])
                ->middleware('throttle:60,1')
                ->name('announcements.dismiss');

            // Settings → Your data (Phase 8b): the practice export, and deleting the practice.
            Route::get('/workspace/exports', [WorkspaceExportController::class, 'index'])->name('workspace.exports.index');
            Route::post('/workspace/exports', [WorkspaceExportController::class, 'store'])
                ->middleware('throttle:6,60')
                ->name('workspace.exports.store');
            Route::get('/workspace/exports/{export}/download', [WorkspaceExportController::class, 'download'])
                ->name('workspace.exports.download');
            Route::post('/workspace/deletion', [WorkspaceDeletionController::class, 'store'])
                ->middleware('throttle:6,1')
                ->name('workspace.deletion.store');
            Route::delete('/workspace/deletion', [WorkspaceDeletionController::class, 'destroy'])
                ->name('workspace.deletion.destroy');

            // Settings → Plan & billing (docs/spec/07, B1–B2): the plan, the trial's usage, the
            // prices and payments; buying through Freemius, claiming a website purchase, the
            // Customer Portal and invoices. Open while read-only or closing, so a practice can
            // always be paid for; everything but reading is the owner's (manageSubscription).
            Route::get('/subscription', [SubscriptionController::class, 'show'])->name('subscription.show');
            Route::get('/subscription/checkout', [SubscriptionController::class, 'checkout'])
                ->middleware('throttle:30,1')
                ->name('subscription.checkout');
            Route::post('/subscription/purchases', [SubscriptionController::class, 'purchase'])
                ->middleware('throttle:10,1')
                ->name('subscription.purchases.store');
            Route::post('/subscription/claims', [SubscriptionController::class, 'claim'])
                ->middleware('throttle:10,1')
                ->name('subscription.claims.store');
            Route::post('/subscription/sync', [SubscriptionController::class, 'sync'])
                ->middleware('throttle:6,1')
                ->name('subscription.sync');
            Route::post('/subscription/portal', [SubscriptionController::class, 'portal'])
                ->middleware('throttle:20,1')
                ->name('subscription.portal');
            Route::get('/subscription/payments/{payment}/invoice', [SubscriptionController::class, 'invoice'])
                ->whereNumber('payment')
                ->middleware('throttle:30,1')
                ->name('subscription.payments.invoice');

            // practice.writable: read-only after the trial or plan (docs/spec/07); reads pass.
            // The person's own things below opt out with withoutMiddleware('practice.writable'):
            // they change the person, not the practice (RouteProtectionTest::WRITABLE_WHEN_READ_ONLY).
            Route::middleware(['practice.active', 'practice.writable'])->group(function () {
                // "throttle:engine" marks every endpoint that may start the ephemeris engine.
                Route::get('/dashboard', DashboardController::class)->middleware('throttle:engine')->name('dashboard');

                // The "Feedback" button: to the operator's admin (Phase 8c).
                Route::post('/feedback', FeedbackController::class)
                    ->middleware('throttle:10,60')
                    ->withoutMiddleware('practice.writable')
                    ->name('feedback.store');

                Route::patch('/workspace', [WorkspaceController::class, 'update'])->name('workspace.update');
                Route::put('/workspace/astrology-methods', [WorkspaceAstrologyMethodController::class, 'update'])
                    ->name('workspace.astrology-methods.update');

                // The person's own email notifications (Settings → Notifications).
                Route::put('/notification-preferences', [NotificationPreferencesController::class, 'update'])
                    ->withoutMiddleware('practice.writable')
                    ->name('notification-preferences.update');
                Route::post('/notification-preferences/test', [NotificationPreferencesController::class, 'test'])
                    ->middleware('throttle:3,10')
                    ->withoutMiddleware('practice.writable')
                    ->name('notification-preferences.test');
                // The bell in the header: notifications in the app (docs/spec/09, "Obaveštenja").
                Route::get('/notifications', [AppNotificationController::class, 'index'])->name('notifications.index');
                Route::post('/notifications/read-all', [AppNotificationController::class, 'readAll'])
                    ->withoutMiddleware('practice.writable')
                    ->name('notifications.read-all');
                Route::post('/notifications/{notification}/read', [AppNotificationController::class, 'read'])
                    ->whereNumber('notification')
                    ->withoutMiddleware('practice.writable')
                    ->name('notifications.read');

                Route::apiResource('astrology-methods', AstrologyMethodController::class)->except('show');

                Route::apiResource('clients', ClientController::class)->except('destroy');
                // Erasing a client on their request (GDPR) works even in a read-only practice:
                // the astrologer is the controller and must be able to honour it without a plan.
                Route::delete('/clients/{client}', [ClientController::class, 'destroy'])
                    ->withoutMiddleware('practice.writable')
                    ->name('clients.destroy');
                Route::put('/clients/{client}/birth-details', [ClientBirthDetailsController::class, 'update'])
                    ->name('clients.birth-details.update');
                Route::middleware('throttle:engine')->group(function () {
                    Route::get('/clients/{client}/chart', [ClientChartController::class, 'show'])->name('clients.chart');
                    Route::get('/clients/{client}/transits', [ClientTransitController::class, 'show'])->name('clients.transits');
                    // Another person's chart laid over the client's, with the composite (Phase 7e).
                    Route::get('/clients/{client}/synastry', [ClientSynastryController::class, 'show'])->name('clients.synastry');
                    // The same three as PDFs (Professional; App\Support\ChartPdf\ChartPdf).
                    Route::get('/clients/{client}/chart/pdf', [ClientChartController::class, 'pdf'])->name('clients.chart.pdf');
                    Route::get('/clients/{client}/transits/pdf', [ClientTransitController::class, 'pdf'])->name('clients.transits.pdf');
                    Route::get('/clients/{client}/synastry/pdf', [ClientSynastryController::class, 'pdf'])->name('clients.synastry.pdf');
                });
                Route::post('/clients/{client}/archive', [ClientArchiveController::class, 'store'])->name('clients.archive');
                Route::delete('/clients/{client}/archive', [ClientArchiveController::class, 'destroy'])->name('clients.restore');

                Route::get('/clients/{client}/timeline', [ClientTimelineController::class, 'index'])->name('clients.timeline');

                // The client portal (Phase 9a, docs/spec/12): the client's access, and the practice's logo.
                Route::get('/clients/{client}/portal', [ClientPortalController::class, 'show'])->name('clients.portal.show');
                Route::post('/clients/{client}/portal/invitation', [ClientPortalController::class, 'invite'])
                    ->middleware('throttle:30,60')
                    ->name('clients.portal.invite');
                Route::delete('/clients/{client}/portal', [ClientPortalController::class, 'revoke'])->name('clients.portal.revoke');
                Route::get('/workspace/logo', [WorkspaceLogoController::class, 'show'])->name('workspace.logo.show');
                Route::post('/workspace/logo', [WorkspaceLogoController::class, 'store'])
                    ->middleware('throttle:20,60')
                    ->name('workspace.logo.store');
                Route::delete('/workspace/logo', [WorkspaceLogoController::class, 'destroy'])->name('workspace.logo.destroy');

                // Related people and links between clients (docs/spec/02, "Povezane osobe").
                Route::get('/clients/{client}/relationships', [ClientRelationshipController::class, 'index'])
                    ->name('clients.relationships.index');
                Route::post('/clients/{client}/relationships', [ClientRelationshipController::class, 'store'])
                    ->name('clients.relationships.store');
                Route::patch('/client-relationships/{relationship}', [ClientRelationshipController::class, 'update'])
                    ->name('client-relationships.update');
                Route::delete('/client-relationships/{relationship}', [ClientRelationshipController::class, 'destroy'])
                    ->name('client-relationships.destroy');
                Route::apiResource('related-people', RelatedPersonController::class)
                    ->except('index')
                    ->parameters(['related-people' => 'relatedPerson']);
                Route::middleware('throttle:engine')->group(function () {
                    Route::get('/related-people/{relatedPerson}/chart', [RelatedPersonChartController::class, 'show'])
                        ->name('related-people.chart');
                    Route::get('/related-people/{relatedPerson}/transits', [RelatedPersonTransitController::class, 'show'])
                        ->name('related-people.transits');
                    Route::get('/related-people/{relatedPerson}/chart/pdf', [RelatedPersonChartController::class, 'pdf'])
                        ->name('related-people.chart.pdf');
                    Route::get('/related-people/{relatedPerson}/transits/pdf', [RelatedPersonTransitController::class, 'pdf'])
                        ->name('related-people.transits.pdf');
                });
                Route::post('/related-people/{relatedPerson}/convert', [RelatedPersonConversionController::class, 'store'])
                    ->name('related-people.convert');

                // The sky itself, nobody's chart (Phase 7d).
                Route::get('/sky', SkyController::class)->middleware('throttle:engine')->name('sky');

                Route::apiResource('services', ServiceController::class);

                // The calendar (docs/spec/10). No DELETE: appointments are cancelled, never removed.
                Route::get('/appointments', [AppointmentController::class, 'index'])->name('appointments.index');
                Route::post('/appointments', [AppointmentController::class, 'store'])
                    ->middleware('idempotent')
                    ->name('appointments.store');
                Route::get('/appointments/{appointment}', [AppointmentController::class, 'show'])->name('appointments.show');
                Route::patch('/appointments/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');
                Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])
                    ->name('appointments.cancel');
                // A request booked in the client portal, answered (Phase 9b).
                Route::post('/appointments/{appointment}/confirm', [AppointmentController::class, 'confirm'])
                    ->name('appointments.confirm');
                Route::post('/appointments/{appointment}/decline', [AppointmentController::class, 'decline'])
                    ->name('appointments.decline');
                // A client's request to move a confirmed appointment, answered (docs/spec/12).
                Route::post('/appointments/{appointment}/move/confirm', [AppointmentController::class, 'confirmMove'])
                    ->name('appointments.move.confirm');
                Route::post('/appointments/{appointment}/move/decline', [AppointmentController::class, 'declineMove'])
                    ->name('appointments.move.decline');

                // Booking in the client portal (Phase 9b, docs/spec/12): the person's own week and
                // exceptions (Settings → Availability) and the practice's rules (Settings → Booking).
                Route::get('/availability', [AvailabilityController::class, 'show'])->name('availability.show');
                Route::put('/availability', [AvailabilityController::class, 'update'])->name('availability.update');
                Route::post('/availability/exceptions', [AvailabilityController::class, 'storeException'])
                    ->name('availability.exceptions.store');
                Route::delete('/availability/exceptions/{exception}', [AvailabilityController::class, 'destroyException'])
                    ->name('availability.exceptions.destroy');
                Route::get('/booking-policy', [BookingPolicyController::class, 'show'])->name('booking-policy.show');
                Route::put('/booking-policy', [BookingPolicyController::class, 'update'])->name('booking-policy.update');

                Route::apiResource('consultations', ConsultationController::class);
                Route::post('/consultations/{consultation}/chart', [ConsultationChartController::class, 'store'])
                    ->middleware('throttle:engine')
                    ->name('consultations.chart.store');
                Route::delete('/consultations/{consultation}/chart', [ConsultationChartController::class, 'destroy'])
                    ->name('consultations.chart.destroy');

                Route::apiResource('notes', NoteController::class);

                // Tasks and follow-ups (docs/spec/02, "Zadaci i follow-up").
                Route::post('/tasks', [TaskController::class, 'store'])->middleware('idempotent')->name('tasks.store');
                Route::apiResource('tasks', TaskController::class)->except('store');

                // What clients paid (docs/spec/02, "Plaćanja"): recorded, never processed.
                Route::get('/payments/summary', [PaymentController::class, 'summary'])->name('payments.summary');
                Route::get('/payments/export', [PaymentController::class, 'export'])->name('payments.export');
                Route::post('/payments', [PaymentController::class, 'store'])->middleware('idempotent')->name('payments.store');
                Route::apiResource('payments', PaymentController::class)->except('store');

                Route::get('/attachments', [AttachmentController::class, 'index'])->name('attachments.index');
                Route::post('/attachments', [AttachmentController::class, 'store'])
                    ->middleware('throttle:60,1')
                    ->name('attachments.store');
                Route::patch('/attachments/{attachment}', [AttachmentController::class, 'update'])->name('attachments.update');
                Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');
                Route::get('/attachments/{attachment}/download', [AttachmentController::class, 'download'])
                    ->name('attachments.download');

                Route::get('/tags', [TagController::class, 'index'])->name('tags.index');

                // Birth-place lookup in the local GeoNames copy.
                Route::get('/places', [PlaceController::class, 'index'])->name('places.index');
                Route::get('/places/nearest', [PlaceController::class, 'nearest'])->name('places.nearest');
            });
        });
    });
});
