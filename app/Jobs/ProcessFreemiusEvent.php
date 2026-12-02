<?php

namespace App\Jobs;

use App\Models\FreemiusPurchase;
use App\Support\Freemius\FreemiusApi;
use App\Support\Freemius\FreemiusPurchases;
use App\Support\Freemius\FreemiusSync;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * One Freemius webhook event, taken in by FreemiusWebhookController (docs/spec/07, B2).
 * Following Freemius' advice the event only says which license to look at: the license
 * is asked for again and FreemiusSync applies it. `license.created` may link a website
 * purchase to its buyer's practice (FreemiusPurchases::fromWebhook); `license.deleted`
 * counts as cancelled; `user.email.changed` updates the address
 * an unclaimed purchase waits for. The job carries ids only, never the payload.
 */
class ProcessFreemiusEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 6;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800, 3600];

    public function __construct(
        public readonly int $eventId,
        public readonly string $type,
        public readonly ?int $licenseId,
        public readonly ?int $userId,
    ) {}

    public function handle(FreemiusSync $sync, FreemiusPurchases $purchases, FreemiusApi $api): void
    {
        $prefix = strtok($this->type, '.');

        if (in_array($prefix, ['license', 'subscription', 'payment'], true) && $this->licenseId !== null) {
            match ($this->type) {
                'license.created' => $purchases->fromWebhook($this->licenseId),
                // Gone at Freemius: whatever the API still says, the practice stops paying with it.
                'license.deleted' => $sync->deleted($this->licenseId),
                default => $sync->license($this->licenseId, via: 'webhook'),
            };
        } elseif ($this->type === 'user.email.changed' && $this->userId !== null) {
            $email = FreemiusSync::email($api->user($this->userId)['email'] ?? null);

            if ($email !== null) {
                FreemiusPurchase::query()->where('freemius_user_id', $this->userId)->update(['email' => $email, 'updated_at' => now()]);
            }
        }

        DB::table('freemius_events')->where('id', $this->eventId)->update(['processed_at' => now()]);
    }
}
