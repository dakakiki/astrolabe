<?php

namespace App\Support\Subscription;

use App\Enums\PlanFeature;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The 403 answers of the trial and the plans (docs/spec/07, B1). Each carries a `code`
 * the SPA reacts to; none is replayed by Idempotency-Key (only successes are stored).
 */
final class SubscriptionRefusal
{
    public const READ_ONLY = 'practice_read_only';

    public const CLIENT_LIMIT = 'trial_client_limit';

    public const CALCULATION_LIMIT = 'trial_calculation_limit';

    public const FEATURE = 'plan_feature_unavailable';

    public static function readOnly(): HttpResponseException
    {
        return self::make(self::READ_ONLY, __('subscription.read_only'));
    }

    public static function clients(int $limit): HttpResponseException
    {
        return self::make(self::CLIENT_LIMIT, __('subscription.client_limit', ['limit' => $limit]), ['limit' => $limit]);
    }

    public static function calculations(int $limit): HttpResponseException
    {
        return self::make(self::CALCULATION_LIMIT, __('subscription.calculation_limit', ['limit' => $limit]), ['limit' => $limit]);
    }

    public static function feature(PlanFeature $feature): HttpResponseException
    {
        return self::make(self::FEATURE, __('subscription.feature.'.$feature->value), ['feature' => $feature->value]);
    }

    private static function make(string $code, string $message, array $extra = []): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => $code, ...$extra], 403));
    }
}
