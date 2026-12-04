<?php

namespace App\Enums;

/**
 * What the audit log records (docs/spec/06, "audit podaci za kritične operacije").
 * A closed list: the frontend has a label for each, and nothing else is written.
 */
enum AuditEvent: string
{
    // The account itself; the person sees these in Settings → Security.
    case Login = 'login';
    case LoginFailed = 'login_failed';
    case Lockout = 'lockout';
    case Logout = 'logout';
    case Registered = 'registered';
    case EmailVerified = 'email_verified';
    case EmailChanged = 'email_changed';
    case PasswordChanged = 'password_changed';
    case PasswordReset = 'password_reset';
    case OtherSessionsSignedOut = 'other_sessions_signed_out';
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorDisabled = 'two_factor_disabled';
    case TwoFactorFailed = 'two_factor_failed';
    case RecoveryCodesRegenerated = 'recovery_codes_regenerated';
    case RecoveryCodeUsed = 'recovery_code_used';
    // Terms, DPA or privacy policy versions accepted or seen (Phase 8c).
    case LegalAccepted = 'legal_accepted';

    // Invitations to register (the operator, from the command line or the admin).
    case InvitationSent = 'invitation_sent';
    case InvitationRevoked = 'invitation_revoked';
    case InvitationAccepted = 'invitation_accepted';

    // The practice's data.
    case PaymentsExported = 'payments_exported';
    case FileDownloaded = 'file_downloaded';
    case RecordDeleted = 'record_deleted';
    case PracticeSettingsChanged = 'practice_settings_changed';

    // The data lifecycle (Phase 8b).
    case ClientErased = 'client_erased';
    case PracticeExportRequested = 'practice_export_requested';
    case PracticeExportDownloaded = 'practice_export_downloaded';
    case PracticeDeletionRequested = 'practice_deletion_requested';
    case PracticeDeletionCancelled = 'practice_deletion_cancelled';
    case PracticeErased = 'practice_erased';
    case RetentionApplied = 'retention_applied';
    case BackupRestored = 'backup_restored';

    // The operator's admin (Phase 8c): what the admin looked at and did.
    case AdminCreated = 'admin_created';
    case AdminViewed = 'admin_viewed';
    case AdminTwoFactorReset = 'admin_two_factor_reset';
    case AdminVerificationResent = 'admin_verification_resent';
    case AccountSuspended = 'account_suspended';
    case AccountRestored = 'account_restored';
    case AdminJobRetried = 'admin_job_retried';
    case AdminJobDeleted = 'admin_job_deleted';
    // Admin → Notifications (19 Nov 2026): which texts of which notification, never the texts.
    case AdminNotificationTextsChanged = 'admin_notification_texts_changed';
    // Admin → Announcements (4 Dec 2026): a banner for every astrologer — published or changed
    // (its id, tone and dates), or removed.
    case AdminAnnouncementSaved = 'admin_announcement_saved';
    case AdminAnnouncementRemoved = 'admin_announcement_removed';
    case FeedbackSent = 'feedback_sent';

    // The client portal (Phase 9a): the astrologer's invitations, and what the client
    // does there (`portal_user_id` is the person then, never `user_id`).
    case PortalInvitationSent = 'portal_invitation_sent';
    case PortalInvitationRevoked = 'portal_invitation_revoked';
    case PortalAccessAccepted = 'portal_access_accepted';
    case PortalAccessRevoked = 'portal_access_revoked';
    case PortalSignedIn = 'portal_signed_in';
    case PortalSignInFailed = 'portal_sign_in_failed';
    case PortalSignedOut = 'portal_signed_out';
    case PortalSessionsRevoked = 'portal_sessions_revoked';
    case PortalFileDownloaded = 'portal_file_downloaded';
    case PortalProfileUpdated = 'portal_profile_updated';

    // Booking in the portal (Phase 9b): the client books, moves or cancels an appointment.
    case PortalAppointmentBooked = 'portal_appointment_booked';
    case PortalAppointmentRescheduled = 'portal_appointment_rescheduled';
    case PortalAppointmentCancelled = 'portal_appointment_cancelled';
    /** A move of a confirmed appointment that waits for the astrologer (manual confirmation). */
    case PortalAppointmentMoveRequested = 'portal_appointment_move_requested';

    // The public booking page (docs/spec/12, "Javna stranica za zakazivanje"): someone new asked
    // for a time (an email went to the address they gave), then confirmed the address — which
    // made them a client with portal access, or used the access they already had.
    case PublicBookingRequested = 'public_booking_requested';
    case PublicBookingConfirmed = 'public_booking_confirmed';

    // The client PWA (Phase 9c): push switched on or off on a device (never its address).
    case PortalPushEnabled = 'portal_push_enabled';
    case PortalPushDisabled = 'portal_push_disabled';

    // The trial and the plan (docs/spec/07, B1): the sweep made a practice read-only, the
    // operator gave a trial more days (how many, and the reason).
    case SubscriptionExpired = 'subscription_expired';
    case TrialExtended = 'trial_extended';
    // Freemius (B2): the practice's plan or its status changed (from → to, plan, cycle, how).
    case SubscriptionChanged = 'subscription_changed';

    /**
     * Events that may mean someone else is trying an account; the admin's audit
     * log shows them on their own and highlights them (Phase 8c).
     *
     * @return list<self>
     */
    public static function warnings(): array
    {
        return [
            self::LoginFailed,
            self::Lockout,
            self::TwoFactorFailed,
            self::RecoveryCodeUsed,
            self::PortalSignInFailed,
        ];
    }
}
