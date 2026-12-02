<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessFreemiusEvent;
use App\Support\Freemius\Freemius;
use App\Support\Freemius\FreemiusSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Freemius' webhooks (docs/spec/07, "Obavezni webhook slučajevi"): no session, no CSRF, no
 * sign-in — the `x-signature` HMAC of the raw body with the product's secret key is the only
 * proof (401 and nothing done without it). Another product's event is ignored; an event
 * seen before is answered 200 again (Freemius retries until it gets one). A new event is
 * stored by id (never its payload) and handed to a queued ProcessFreemiusEvent, which asks
 * the API itself.
 */
class FreemiusWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $raw = $request->getContent();

        if (! Freemius::configured() || ! FreemiusSignature::webhookIsValid($raw, $request->header('x-signature'))) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $event = json_decode($raw, true);

        if (! is_array($event) || ! is_scalar($event['id'] ?? null) || ! is_string($event['type'] ?? null) || (string) $event['id'] === '') {
            return response()->json(['message' => 'Not an event.'], 400);
        }

        if ((int) ($event['plugin_id'] ?? 0) !== Freemius::productId()) {
            return response()->json(['data' => ['received' => false]]);
        }

        $type = mb_substr($event['type'], 0, 64);
        $licenseId = self::licenseId($event);
        $userId = self::id($event['user_id'] ?? null) ?? self::id($event['objects']['user']['id'] ?? null);

        $stored = DB::table('freemius_events')->insertOrIgnore([
            'event_id' => mb_substr((string) $event['id'], 0, 64),
            'type' => $type,
            'license_id' => $licenseId,
            'received_at' => now(),
        ]);

        if ($stored === 1) {
            $id = (int) DB::table('freemius_events')->where('event_id', mb_substr((string) $event['id'], 0, 64))->value('id');
            ProcessFreemiusEvent::dispatch($id, $type, $licenseId, $userId);
        }

        return response()->json(['data' => ['received' => true]]);
    }

    /**
     * The license an event is about: its own object, or the one its subscription or
     * payment belongs to.
     *
     * @param  array<string, mixed>  $event
     */
    private static function licenseId(array $event): ?int
    {
        $objects = is_array($event['objects'] ?? null) ? $event['objects'] : [];
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];

        return self::id($objects['license']['id'] ?? null)
            ?? self::id($objects['subscription']['license_id'] ?? null)
            ?? self::id($objects['payment']['license_id'] ?? null)
            ?? self::id($data['license_id'] ?? null);
    }

    private static function id(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
