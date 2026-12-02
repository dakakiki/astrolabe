<?php

namespace App\Enums;

/**
 * The practice's subscription as the app sees it (docs/spec/07, "Subscription status i pristup").
 * Freemius' own states are translated to these (B2).
 */
enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    // A renewal was not paid: the plan keeps working until `grace_ends_at`.
    case PastDue = 'past_due';
    // Cancelled: the plan keeps working until `current_period_ends_at`.
    case Cancelled = 'cancelled';
    // Read-only: the trial or the paid period is over.
    case Expired = 'expired';
}
