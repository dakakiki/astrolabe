<?php

namespace App\Support\Legal;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * A legal document (Phase 8c; one file each since 2 Dec 2026): `<document>.md`
 * with a short header —
 *
 *     ---
 *     title: Terms of Service
 *     updated: 2026-12-02
 *     ---
 *
 * A change is made in the file itself, with a new `updated` date; nobody is
 * notified and nothing is accepted again (user, 2 Dec 2026). The date is also
 * the "version" a registration records as accepted.
 *
 * The text is ours, kept in the repository and reviewed like code; its HTML
 * is rendered with raw HTML stripped and unsafe links refused all the same.
 */
final class LegalDocument
{
    /**
     * @param  'terms'|'dpa'|'privacy'|string  $slug
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $version,
        public readonly string $title,
        public readonly ?CarbonImmutable $updatedOn,
        public readonly bool $requiresAcceptance,
        public readonly string $markdown,
    ) {}

    public static function fromFile(string $slug, string $path, bool $requiresAcceptance): self
    {
        $contents = str_replace("\r\n", "\n", (string) file_get_contents($path));
        $header = [];

        if (preg_match('/\A---\n(.*?)\n---\n/s', $contents, $match) === 1) {
            foreach (explode("\n", $match[1]) as $line) {
                if (str_contains($line, ':')) {
                    [$key, $value] = array_map('trim', explode(':', $line, 2));
                    $header[$key] = $value;
                }
            }
            $contents = substr($contents, strlen($match[0]));
        }

        $updated = ($header['updated'] ?? '') !== '' ? CarbonImmutable::parse($header['updated']) : null;

        return new self(
            slug: $slug,
            version: $updated?->toDateString() ?? '',
            title: $header['title'] ?? Str::headline($slug),
            updatedOn: $updated,
            requiresAcceptance: $requiresAcceptance,
            markdown: ltrim($contents),
        );
    }

    /**
     * The text as HTML, each second-level heading with an id for the contents.
     *
     * @return array{html: string, sections: list<array{id: string, title: string}>}
     */
    public function render(): array
    {
        $html = (string) Str::markdown($this->markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        $sections = [];
        $html = preg_replace_callback('/<h2>(.*?)<\/h2>/s', function (array $match) use (&$sections) {
            $title = html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5);
            $id = Str::slug($title) ?: 'section-'.(count($sections) + 1);
            $sections[] = ['id' => $id, 'title' => $title];

            return '<h2 id="'.e($id).'">'.$match[1].'</h2>';
        }, $html);

        return ['html' => $html, 'sections' => $sections];
    }

    /**
     * @return array<string, mixed>
     */
    public function summaryArray(): array
    {
        return [
            'slug' => $this->slug,
            'version' => $this->version,
            'title' => $this->title,
            'updated_on' => $this->updatedOn?->toDateString(),
            'requires_acceptance' => $this->requiresAcceptance,
        ];
    }
}
