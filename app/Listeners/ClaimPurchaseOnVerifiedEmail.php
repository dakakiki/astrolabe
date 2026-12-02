<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Freemius\Freemius;
use App\Support\Freemius\FreemiusPurchases;
use App\Support\Freemius\FreemiusSync;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A plan bought on the website before registering (docs/spec/07, "Tok kupovine"): when the
 * owner confirms the address the purchase was made with, it becomes their practice's plan
 * and the trial ends. Queued — Freemius is asked first, and a slow or failed answer must
 * not hold up (or fail) the confirmation; the queue tries again.
 */
class ClaimPurchaseOnVerifiedEmail implements ShouldQueue
{
    public int $tries = 5;

    public function __construct(private readonly FreemiusPurchases $purchases) {}

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /** Only when a purchase waits for this address: nothing is queued for everyone else. */
    public function shouldQueue(Verified $event): bool
    {
        return $event->user instanceof User
            && Freemius::configured()
            && FreemiusPurchases::waitingFor(FreemiusSync::email($event->user->email))->exists();
    }

    public function handle(Verified $event): void
    {
        if ($event->user instanceof User && $event->user->hasVerifiedEmail()) {
            $this->purchases->forVerifiedOwner($event->user);
        }
    }
}
