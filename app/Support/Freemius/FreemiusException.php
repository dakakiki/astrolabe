<?php

namespace App\Support\Freemius;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Freemius did not answer, or answered with an error (FreemiusApi). The message names the
 * request's kind and the status, never a key, an address or the answer's body. Rendered
 * as 502 `freemius_unavailable` (503 when the keys are missing); a caller that can say
 * more (a license that does not exist) catches it first.
 */
final class FreemiusException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }

    public static function notConfigured(): self
    {
        return new self('Freemius is not configured.');
    }

    public function notFound(): bool
    {
        return $this->status === 404;
    }

    public function render(): JsonResponse
    {
        $configured = Freemius::configured();

        return response()->json([
            'message' => __($configured ? 'subscription.freemius.unavailable' : 'subscription.freemius.not_configured'),
            'code' => $configured ? 'freemius_unavailable' : 'freemius_not_configured',
        ], $configured ? 502 : 503);
    }
}
