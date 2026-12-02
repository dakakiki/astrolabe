<?php

namespace App\Support\Freemius;

/**
 * Freemius' signatures, all HMAC-SHA256 with the product's secret key (docs/spec/07, B2):
 *
 * - a webhook carries `x-signature` over its raw body;
 * - the website's "redirect after purchase" appends `signature` over the whole URL
 *   without it (the official SDK hashes "%20" as "+");
 * - the checkout's sandbox mode takes a token made from a moment and the keys.
 *
 * Always compared with hash_equals; a missing key never verifies anything.
 */
final class FreemiusSignature
{
    public static function webhookIsValid(string $rawBody, ?string $signature): bool
    {
        $secret = (string) config('astrolabe.freemius.secret_key');

        if ($secret === '' || ! is_string($signature) || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower(trim($signature)));
    }

    /**
     * The absolute URL exactly as the browser had it. Freemius signs the URL it redirected
     * to, so the `signature` parameter is taken out of it as it stands — "&signature=…", or
     * "?signature=…" when it comes first — and nothing else is touched.
     */
    public static function redirectIsValid(string $url): bool
    {
        $secret = (string) config('astrolabe.freemius.secret_key');
        // A fragment never reaches a server, so Freemius signed none.
        $url = explode('#', $url, 2)[0];

        if ($secret === '' || ! preg_match('/[?&]signature=([^&]*)/', $url, $match) || $match[1] === '') {
            return false;
        }

        $signature = strtolower(rawurldecode($match[1]));
        $clean = self::withoutSignature($url);

        return hash_equals(hash_hmac('sha256', str_replace('%20', '+', $clean), $secret), $signature);
    }

    /** The URL with its `signature` parameter taken out (and nothing else changed). */
    public static function withoutSignature(string $url): string
    {
        $clean = preg_replace('/&signature=[^&]*/', '', $url, 1, $count);

        if ($count === 0) {
            // First: "?signature=x&a=b" → "?a=b", "?signature=x" → "".
            $clean = preg_replace(['/\?signature=[^&]*&/', '/\?signature=[^&]*/'], ['?', ''], $url, 1);
        }

        return (string) $clean;
    }

    /**
     * The checkout's sandbox token: md5(ctx . product id . secret key . public key . 'checkout'),
     * `ctx` being the moment (Unix seconds) it was made.
     *
     * @return array{token: string, ctx: string}
     */
    public static function sandboxToken(int $moment): array
    {
        $ctx = (string) $moment;

        return [
            'token' => md5($ctx.Freemius::productId().config('astrolabe.freemius.secret_key').config('astrolabe.freemius.public_key').'checkout'),
            'ctx' => $ctx,
        ];
    }
}
