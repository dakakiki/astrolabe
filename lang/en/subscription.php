<?php

return [
    'read_only' => 'This practice is read-only: its trial or plan has ended. Choose a plan to make changes again — you can still view and export everything.',
    'client_limit' => 'The trial includes up to :limit clients, archived ones too. Choose a plan to add more.',
    'calculation_limit' => "The trial includes :limit chart calculations a day, and today's are used up. Charts you already opened still work; a plan has no limit.",
    'feature' => [
        'portal' => 'The client portal comes with the Professional plan.',
        'branding' => 'Branding is part of the Professional plan.',
        'chart_snapshot' => 'Attaching a chart to a consultation comes with a paid plan.',
        'chart_pdf' => 'Chart PDFs come with the Professional plan.',
    ],

    // Paying through Freemius (docs/spec/07, B2): the answers of the billing endpoints.
    'freemius' => [
        'not_configured' => 'Payments are not set up on this server yet.',
        'unavailable' => 'The payment service did not answer. Please try again in a minute.',
        'purchase_linked_elsewhere' => 'This purchase already belongs to another practice.',
        'subscription_active' => 'This practice already has a plan. Change or cancel it in Manage billing.',
        'no_license' => 'This practice has no purchased plan to refresh yet.',
        'no_freemius_user' => 'Billing opens once this practice has bought a plan.',
        'purchase_not_found' => 'We could not find this purchase. If you have just paid, wait a minute and press Refresh.',
        'purchase_email_mismatch' => 'This purchase was made with another email address. Open the link from the page after paying to claim it.',
        'invalid_signature' => 'This purchase link is not valid. Open it again from the page you saw after paying.',
        'unknown_plan' => 'This purchase is for a plan the app does not know. Please contact support.',
    ],
];
