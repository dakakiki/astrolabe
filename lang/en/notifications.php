<?php

// Email to the astrologer (docs/spec/10, "Notifikacije"). Generic on purpose:
// times and links, never a client's name, a task title or anything private.
return [
    'greeting' => 'Hello :name,',
    'settings' => 'Reminder times, the morning email and quiet hours are in [Settings → Notifications](:url).',

    'reminder' => [
        'subject' => 'Reminder: appointment on :when',
        'line' => 'You have an appointment on :day, :start – :end (:zone).',
        'action' => 'Open in the calendar',
        'private' => 'For privacy, reminders never name your client. The details open after you sign in.',
    ],

    'digest' => [
        'subject' => '{1} 1 task due today|[2,*] :count tasks due today',
        'today' => '{1} In :practice, 1 task is due today.|[2,*] In :practice, :count tasks are due today.',
        'overdue' => '{1} 1 more is overdue.|[2,*] :count more are overdue.',
        'action' => 'Open your tasks',
        'private' => 'For privacy, this email shows no task titles or client names. They open after you sign in.',
    ],

    'test' => [
        'subject' => 'Test email from :app',
        'line' => 'Email works: you asked for this message on :time (:zone).',
        'action' => 'Notification settings',
    ],

    // What a client did in the client portal (Phase 9b, "New portal booking"):
    // the time, the service and a link — never the client's name or their message.
    'portal_booking' => [
        'span' => ':day, :start – :end',
        'service' => 'Service: :service',
        'action' => 'Open in the calendar',
        'private' => 'For privacy, these emails never name your client or repeat their message. The details open after you sign in.',
        'settings' => 'Emails about portal bookings and quiet hours are in [Settings → Notifications](:url).',
        'booked' => [
            'subject' => 'New booking: :when',
            'line' => 'A client booked an appointment in your client portal: :when (:zone).',
        ],
        'requested' => [
            'subject' => 'Booking request: :when',
            'line' => 'A client asked for an appointment in your client portal: :when (:zone).',
            'confirm' => 'The time is held until you confirm or decline the request in the calendar.',
            'action' => 'Confirm or decline',
        ],
        'moved' => [
            'subject' => 'Appointment moved to :when',
            'line' => 'A client moved their appointment in your client portal from :from to :when (:zone).',
        ],
        'move_requested' => [
            'subject' => 'Move request: :when',
            'line' => 'A client asked in your client portal to move their appointment from :from to :when (:zone).',
            'confirm' => 'The appointment stays at its time, and the new one is held, until you confirm or decline the move in the calendar.',
            'action' => 'Confirm or decline',
        ],
        'cancelled' => [
            'subject' => 'Appointment cancelled: :when',
            'line' => 'A client cancelled their appointment in your client portal: :when (:zone). The time is free again.',
        ],
    ],

    // The data lifecycle (Phase 8b): exports and deleting a practice.
    'export_ready' => [
        'subject' => 'Your practice export is ready',
        'line' => 'The export of :practice you asked for is ready: a ZIP with your clients, consultations, notes, files and charts.',
        'link' => 'The button works for :hours hours and only while you are signed in as the owner of the practice.',
        'kept' => 'You can also download it in Settings → Your data until :date. Then it is deleted.',
        'action' => 'Download the export',
        'private' => 'The file holds the personal data of your clients. Keep it somewhere safe.',
    ],

    'deletion_scheduled' => [
        'subject' => 'Your practice will be deleted on :date',
        'line' => ':practice is scheduled for deletion. On :date it will be deleted for good: clients, consultations, notes, files, charts and payments, and the accounts that belong only to it.',
        'cancel' => 'Until then you can cancel the deletion in the app. You can also download an export of everything first.',
        'action' => 'Open AstroLabe',
        'not_you' => 'If you did not ask for this, sign in, cancel the deletion and change your password.',
        // Scheduled by the app itself after the practice was read-only without a plan (docs/spec/07).
        'unpaid' => 'It has been read-only for :days days without a plan. Choose a plan before that day to keep it with everything in it; you can also download an export of everything first.',
    ],

    'deletion_cancelled' => [
        'subject' => 'Your practice will not be deleted',
        'line' => 'The deletion of :practice was cancelled. Everything stays as it was.',
        'action' => 'Open AstroLabe',
    ],

    'deleted' => [
        'subject' => 'Your practice was deleted',
        'greeting' => 'Hello,',
        'line' => ':practice was deleted for good, as its owner asked. Its data is gone from the app; backup copies are overwritten within :days days.',
        'account' => 'Your AstroLabe account was deleted with it.',
        'thanks' => 'Thank you for using AstroLabe.',
    ],

    // The trial and the plan (docs/spec/07, B1): to the owner, always by email, even from a
    // read-only practice. The button opens Settings → Plan & billing.
    'subscription' => [
        'action' => 'Choose a plan',
        'trial_ending' => [
            'subject' => 'Your AstroLabe trial ends on :date',
            'line' => 'The trial of :practice ends on :date. Choose a plan before then to keep working without a break; everything you entered stays as it is.',
            'after' => 'Without a plan the practice becomes read-only: you can still sign in, see everything and download an export, but not add or change anything.',
            'no_card' => 'Nothing is charged by itself: the trial never asked for a card.',
        ],
        'read_only' => [
            'trial' => [
                'subject' => 'Your AstroLabe trial has ended',
                'line' => 'The trial of :practice has ended, so the practice is now read-only.',
            ],
            'plan' => [
                'subject' => 'Your AstroLabe plan has ended',
                'line' => 'The plan of :practice has ended, so the practice is now read-only.',
            ],
            'what' => 'You can still sign in, see everything and download an export of all your data. Choose a plan to add and change things again; nothing was deleted.',
            'kept' => 'Without a plan, the practice will be scheduled for deletion on :date.',
        ],
        'deletion_warning' => [
            'subject' => 'Your practice will be scheduled for deletion on :date',
            'line' => ':practice has been read-only for a while. If no plan is chosen by :date, it will be scheduled for deletion.',
            'then' => 'From then on it is closed, and :days days later it is deleted for good: clients, consultations, notes, files, charts and payments.',
            'keep' => 'Choose a plan to keep everything as it is. You can also download an export of all your data in Settings → Your data.',
        ],
        'trial_extended' => [
            'subject' => 'Your AstroLabe trial now runs until :date',
            'line' => 'Your trial of :practice was extended by :days days. It now ends on :date.',
            'reopened' => 'The practice is no longer read-only: you can add and change things again, and everything is as you left it.',
            'action' => 'See your plan',
        ],
        // A renewal was not paid (B2): once per failed spell.
        'payment_failed' => [
            'subject' => 'Your AstroLabe payment did not go through',
            'line' => 'The renewal of the plan of :practice could not be charged — the card may have expired or been declined.',
            'keeps' => 'Everything keeps working until :date while the payment is tried again. Update your card before then to keep the plan.',
            'after' => 'Without a payment by then, the practice becomes read-only; nothing is deleted.',
            'action' => 'Update your card',
        ],
    ],

    'digest_in_quiet_hours' => 'Choose a time outside your quiet hours.',
];
