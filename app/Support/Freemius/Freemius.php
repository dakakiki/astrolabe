<?php

namespace App\Support\Freemius;

use App\Enums\Plan;

/**
 * The Freemius settings as the app reads them (config `astrolabe.freemius`; docs/spec/07, B2):
 * whether it is set up at all, the product, the plans by id, and which environment's
 * licenses count. Nothing here talks to Freemius.
 */
final class Freemius
{
    public const SANDBOX = 1;

    /** All four keys present; without them nothing is bought, synced or taken in. */
    public static function configured(): bool
    {
        return self::productId() !== null
            && filled(config('astrolabe.freemius.api_token'))
            && filled(config('astrolabe.freemius.secret_key'))
            && filled(config('astrolabe.freemius.public_key'));
    }

    public static function productId(): ?int
    {
        $id = (int) config('astrolabe.freemius.product_id');

        return $id > 0 ? $id : null;
    }

    public static function storeId(): int
    {
        return (int) config('astrolabe.freemius.store_id');
    }

    public static function sandbox(): bool
    {
        return (bool) config('astrolabe.freemius.sandbox');
    }

    /** Test purchases (environment 1) count only in sandbox mode; real ones always. */
    public static function acceptsEnvironment(mixed $environment): bool
    {
        return (int) $environment !== self::SANDBOX || self::sandbox();
    }

    /** The app's plan for a Freemius plan id; null for one the app does not know. */
    public static function planFor(mixed $planId): ?Plan
    {
        foreach (Plan::cases() as $plan) {
            if ((int) $planId > 0 && self::planId($plan) === (int) $planId) {
                return $plan;
            }
        }

        return null;
    }

    public static function planId(Plan $plan): int
    {
        return (int) config("astrolabe.freemius.plans.{$plan->value}");
    }

    /** Freemius' billing cycle in months (1, 12; 0 = lifetime) as the app names it. */
    public static function cycle(mixed $months): ?string
    {
        return match ((int) $months) {
            1 => 'monthly',
            12 => 'annual',
            default => null,
        };
    }
}
