<?php

namespace App\Support\Freemius;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The Freemius REST API, product scope (docs/spec/07, B2): `Authorization: Bearer` with the
 * product's API token, which never leaves the server — the invoice PDF is fetched here and
 * passed on. A dropped connection is tried once more; any 4xx/5xx throws FreemiusException
 * at once. Tests fake it with Http::fake() and Http::preventStrayRequests().
 *
 * Answers are Freemius' entities as arrays: a license (`id, plan_id, pricing_id, user_id,
 * quota, expiration, is_cancelled, environment, …`), its subscription (`id, billing_cycle,
 * next_payment, canceled_at, …`), a user (`id, email, first, last`), payments.
 */
class FreemiusApi
{
    /**
     * @return array<string, mixed>
     */
    public function license(int $licenseId): array
    {
        return $this->entity($this->get("licenses/{$licenseId}.json"), 'license');
    }

    /**
     * The subscription that renews the license; null when it has none (a license given by
     * hand, or a lifetime one).
     *
     * @return array<string, mixed>|null
     */
    public function licenseSubscription(int $licenseId): ?array
    {
        try {
            $body = $this->get("licenses/{$licenseId}/subscription.json");
        } catch (FreemiusException $e) {
            if ($e->notFound()) {
                return null;
            }

            throw $e;
        }

        // The license's one subscription, or a list of them (the newest first).
        if (isset($body['subscriptions'][0]) && is_array($body['subscriptions'][0])) {
            $body = $body['subscriptions'][0];
        }

        $subscription = $this->entity($body, 'subscription', required: false);

        return $subscription === [] ? null : $subscription;
    }

    /**
     * @return array<string, mixed>
     */
    public function user(int $userId): array
    {
        return $this->entity($this->get("users/{$userId}.json"), 'user');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function userByEmail(string $email): ?array
    {
        $users = $this->get('users.json', ['email' => $email])['users'] ?? [];

        return is_array($users) && isset($users[0]) && is_array($users[0]) ? $users[0] : null;
    }

    /**
     * The user's payments and refunds, newest first, with their tax (`extended`).
     *
     * @return list<array<string, mixed>>
     */
    public function payments(int $userId): array
    {
        $payments = $this->get("users/{$userId}/payments.json", ['count' => 50, 'extended' => 'true'])['payments'] ?? [];

        return is_array($payments) ? array_values(array_filter($payments, 'is_array')) : [];
    }

    /** The invoice of a payment as a PDF (its bytes). */
    public function invoicePdf(int $paymentId): string
    {
        return $this->send('get', "payments/{$paymentId}/invoice.pdf", [], 'invoice')->body();
    }

    /**
     * A sign-in link to the Customer Portal for the user, valid for five minutes, opening
     * at `$next` (a portal path such as "/store/23237/subscriptions").
     */
    public function portalLink(int $userId, ?string $next = null): string
    {
        $link = $this->send('post', 'portal/login.json', ['id' => $userId], 'portal')->json('link');

        if (! is_string($link) || ! str_starts_with($link, 'https://')) {
            throw new FreemiusException('Freemius answered the portal sign-in without a link.');
        }

        if ($next === null) {
            return $link;
        }

        return $link.(str_contains($link, '?') ? '&' : '?').'next='.urlencode($next);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query = []): array
    {
        $body = $this->send('get', $path, $query, strtok($path, '/'))->json();

        if (! is_array($body)) {
            throw new FreemiusException("Freemius answered {$this->kind($path)} without JSON.");
        }

        return $body;
    }

    /**
     * @param  array<string, mixed>  $data  the query of a GET, the JSON body of a POST
     */
    private function send(string $method, string $path, array $data, string $kind): Response
    {
        $productId = Freemius::productId();

        if (! Freemius::configured() || $productId === null) {
            throw FreemiusException::notConfigured();
        }

        try {
            $response = $this->client()->{$method}("products/{$productId}/{$path}", $data);
        } catch (ConnectionException) {
            throw new FreemiusException("Freemius could not be reached ({$kind}).");
        }

        if ($response->failed()) {
            throw new FreemiusException("Freemius answered {$response->status()} ({$kind}).", $response->status());
        }

        return $response;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('astrolabe.freemius.api_base'), '/').'/')
            ->withToken((string) config('astrolabe.freemius.api_token'))
            ->acceptJson()
            ->timeout((int) config('astrolabe.freemius.timeout'))
            // Only a connection that failed is tried again; an answer, even an error, is final.
            ->retry(2, 250, fn ($exception) => $exception instanceof ConnectionException, throw: false);
    }

    /**
     * Freemius returns an entity as the body itself; some answers wrap it in its name.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function entity(array $body, string $name, bool $required = true): array
    {
        $entity = isset($body[$name]) && is_array($body[$name]) ? $body[$name] : $body;

        if (! isset($entity['id'])) {
            if (! $required) {
                return [];
            }

            throw new FreemiusException("Freemius answered the {$name} without an id.");
        }

        return $entity;
    }

    private function kind(string $path): string
    {
        return (string) strtok($path, '/');
    }
}
