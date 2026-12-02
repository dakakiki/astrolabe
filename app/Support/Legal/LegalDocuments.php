<?php

namespace App\Support\Legal;

use App\Models\LegalAcceptance;
use App\Models\User;

/**
 * The legal documents (Phase 8c; config `astrolabe.legal`): one Markdown file
 * each, `<path>/<document>.md`, with the date of its last change.
 *
 * Since 2 Dec 2026 a change is only a new text and date (user: no notices, no
 * accepting again). The Terms and the DPA are accepted once, at registration,
 * and that acceptance is recorded with the date of the text the page showed.
 */
final class LegalDocuments
{
    /** @var array<string, array<string, LegalDocument>> documents by slug, per path */
    private static array $loaded = [];

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_keys(config('astrolabe.legal.documents'));
    }

    public static function current(string $slug): ?LegalDocument
    {
        return self::load()[$slug] ?? null;
    }

    /**
     * The documents, in the configured order.
     *
     * @return list<LegalDocument>
     */
    public static function inForce(): array
    {
        return array_values(array_filter(array_map(self::current(...), self::slugs())));
    }

    /**
     * Where people read a document: its page on the website (`astrolabe.site_url`,
     * e.g. https://astrolabepractice.com/legal/terms/), which shows the text this
     * app serves from `GET /api/v1/legal/{document}`.
     */
    public static function url(string $slug): string
    {
        return rtrim((string) config('astrolabe.site_url'), '/').'/legal/'.rawurlencode($slug).'/';
    }

    /**
     * Document => the date of its text, e.g. `['terms' => '2026-12-02', …]` — what a
     * registration records as accepted.
     *
     * @return array<string, string>
     */
    public static function currentVersions(): array
    {
        return collect(self::inForce())->mapWithKeys(fn (LegalDocument $document) => [$document->slug => $document->version])->all();
    }

    /**
     * What the person accepted (or, for the privacy policy, saw) at registration:
     * document => the date of that text and when. Admins accept nothing.
     *
     * @return array<string, array{version: string, accepted_at: string}>
     */
    public static function acceptedBy(User $user): array
    {
        $rows = $user->relationLoaded('legalAcceptances')
            ? $user->legalAcceptances
            : $user->legalAcceptances()->get();

        return $rows->sortByDesc('accepted_at')->unique('document')->mapWithKeys(fn (LegalAcceptance $row) => [
            $row->document => ['version' => $row->version, 'accepted_at' => $row->accepted_at->toIso8601ZuluString()],
        ])->all();
    }

    /** Forget what was read (tests that publish their own text). */
    public static function flush(): void
    {
        self::$loaded = [];
    }

    /**
     * @return array<string, LegalDocument>
     */
    private static function load(): array
    {
        $path = rtrim((string) config('astrolabe.legal.path'), '/\\');

        return self::$loaded[$path] ??= collect(config('astrolabe.legal.documents'))
            ->map(function (array $settings, string $slug) use ($path) {
                $file = $path.DIRECTORY_SEPARATOR.$slug.'.md';

                return is_file($file) ? LegalDocument::fromFile($slug, $file, (bool) ($settings['acceptance'] ?? false)) : null;
            })
            ->filter()
            ->all();
    }
}
