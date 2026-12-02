<?php

namespace App\Support\Freemius;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A purchase or billing step the app refuses (docs/spec/07, B2), with a `code` the SPA
 * reacts to. Thrown where it is found — in a request or in the webhook's job, which
 * catches it and leaves the purchase unclaimed — and rendered as JSON in a request.
 */
final class BillingRefusal extends RuntimeException
{
    // 409: the state of things does not allow it.
    public const LINKED_ELSEWHERE = 'purchase_linked_elsewhere';

    public const SUBSCRIPTION_ACTIVE = 'subscription_active';

    public const NO_LICENSE = 'no_license';

    public const NO_CUSTOMER = 'no_freemius_user';

    // 422: what was sent does not prove a purchase of this practice.
    public const NOT_FOUND = 'purchase_not_found';

    public const EMAIL_MISMATCH = 'purchase_email_mismatch';

    public const INVALID_SIGNATURE = 'invalid_signature';

    public const UNKNOWN_PLAN = 'unknown_plan';

    private const STATUS = [
        self::LINKED_ELSEWHERE => 409,
        self::SUBSCRIPTION_ACTIVE => 409,
        self::NO_LICENSE => 409,
        self::NO_CUSTOMER => 409,
        self::NOT_FOUND => 422,
        self::EMAIL_MISMATCH => 422,
        self::INVALID_SIGNATURE => 422,
        self::UNKNOWN_PLAN => 422,
    ];

    public function __construct(public readonly string $reason)
    {
        parent::__construct("Billing refused: {$reason}.");
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public function status(): int
    {
        return self::STATUS[$this->reason] ?? 409;
    }

    /** Refusals are answers, not faults: nothing for the log or the operator. */
    public function report(): bool
    {
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => __("subscription.freemius.{$this->reason}"),
            'code' => $this->reason,
        ], $this->status());
    }
}
