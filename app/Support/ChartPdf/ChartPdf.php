<?php

namespace App\Support\ChartPdf;

use App\Models\Client;
use App\Models\RelatedPerson;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Portal\PracticeLogo;
use Carbon\CarbonImmutable;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The chart as a PDF to keep or hand over (docs/spec/11, "Izvoz karte u PDF";
 * Professional, docs/spec/07): the wheel drawn as on the page, the tables
 * beside it, the practice's name and logo, and what produced the chart. Built
 * from the same data the page reads — never a calculation of its own.
 *
 * dompdf runs closed: no remote files, no PHP or JavaScript in the document,
 * its own font cache under storage/. Everything in the HTML is escaped by
 * Blade or generated here.
 */
final class ChartPdf
{
    /** PDF points in a millimetre. */
    private const MM = 72 / 25.4;

    private readonly ChartPdfText $text;

    public function __construct()
    {
        $this->text = new ChartPdfText;
    }

    /** @param  array<string, mixed>  $chart  ChartResource's array */
    public function natal(Client|RelatedPerson $subject, array $chart, User $user): Response
    {
        $name = $subject->fullName();

        return $this->document('natal', $subject->workspace, $user, [
            'title' => __('pdf.titles.natal'),
            'subtitle' => $name,
            'people' => [$this->person($subject)],
            'wheel' => $this->wheel()->render($chart),
            'wheelNote' => null,
            'notes' => $this->chartNotes($chart),
            'method' => $this->method($chart),
            'chart' => $this->chartTables($chart),
            'engine' => $chart['engine'] ?? null,
        ], [$name, __('pdf.file.natal')]);
    }

    /** @param  array<string, mixed>  $report  ShowsTransits' data, `natal` resolved */
    public function transits(Client|RelatedPerson $subject, array $report, string $zone, User $user): Response
    {
        $natal = $report['natal'];
        $name = $subject->fullName();
        $moment = CarbonImmutable::parse($report['moment'])->setTimezone($zone);
        $momentText = $moment->translatedFormat('j F Y, H:i').' ('.$zone.')';
        $natalPoints = $this->longitudes($natal);
        $transiting = [];
        foreach ($report['positions'] as $position) {
            $transiting[$position['body']] = (float) $position['longitude'];
        }

        $contacts = array_values(array_filter(
            $report['contacts'],
            fn (array $c) => isset($transiting[$c['transit']], $natalPoints[$c['natal']]),
        ));

        $notes = [];
        if (($natal['time_accuracy'] ?? null) === 'unknown') {
            $notes[] = __('pdf.notes.transits_unknown');
        } elseif (($natal['time_accuracy'] ?? null) === 'approximate') {
            $notes[] = __('pdf.notes.transits_approximate');
        }

        return $this->document('transits', $subject->workspace, $user, [
            'title' => __('pdf.titles.transits'),
            'subtitle' => __('pdf.subtitles.transits', ['name' => $name, 'moment' => $momentText]),
            'people' => [$this->person($subject)],
            'wheel' => $this->wheel()->render(
                $natal,
                $report['positions'],
                array_map(fn (array $c) => [
                    'type' => $c['type'], 'orb' => $c['orb'], 'from' => $transiting[$c['transit']], 'to' => $natalPoints[$c['natal']],
                ], $contacts),
            ),
            'wheelNote' => __('pdf.wheel_notes.transits', ['moment' => $momentText]),
            'notes' => $notes,
            'method' => $this->method($natal),
            'transits' => [
                'contacts' => array_map(fn (array $c) => $c + [
                    'exact_dates' => $c['exact'] === null ? null : array_map(
                        fn (string $at) => CarbonImmutable::parse($at)->setTimezone($zone)->translatedFormat('j M Y'),
                        $c['exact'],
                    ),
                ], $report['contacts']),
                'positions' => $this->positionRows(['positions' => $report['positions']]),
                'hasHouses' => ! empty($natal['houses']),
            ],
            'engine' => $report['engine'] ?? null,
        ], [$name, __('pdf.file.transits'), $moment->format('Y-m-d')]);
    }

    /**
     * @param  array<string, mixed>  $data  ClientSynastryController's data: client, other (each with `chart`), contacts, overlays, composite
     */
    public function synastry(Client $client, Client|RelatedPerson $other, array $data, string $view, User $user): Response
    {
        $clientName = $client->fullName();
        $otherName = $other->fullName();
        $clientChart = $data['client']['chart'];
        $otherChart = $data['other']['chart'];
        $people = [$this->person($client), $this->person($other)];

        if ($view === 'composite') {
            $composite = $data['composite'];
            $notes = [__('pdf.notes.composite_method')];
            if (empty($composite['angles'])) {
                $notes[] = __('pdf.notes.composite_unknown');
            }

            return $this->document('composite', $client->workspace, $user, [
                'title' => __('pdf.titles.composite'),
                'subtitle' => __('pdf.subtitles.composite', ['client' => $clientName, 'other' => $otherName]),
                'people' => $people,
                'wheel' => $this->wheel()->render($composite),
                'wheelNote' => __('pdf.wheel_notes.composite'),
                'notes' => $notes,
                'method' => $this->method($clientChart, $composite['houses']['system'] ?? null),
                'chart' => $this->chartTables($composite, positionsTitle: __('pdf.synastry.composite_positions'), aspectsTitle: __('pdf.synastry.composite_aspects')),
                'engine' => $clientChart['engine'] ?? null,
            ], [$clientName, $otherName, __('pdf.file.composite')]);
        }

        $outer = $this->outerPoints($otherChart);
        $theirs = $this->longitudes($otherChart);
        $ours = $this->longitudes($clientChart);
        $contacts = array_values(array_filter($data['contacts'], fn (array $c) => isset($theirs[$c['a']], $ours[$c['b']])));

        $notes = [];
        foreach ([[$clientChart, $clientName], [$otherChart, $otherName]] as [$chart, $name]) {
            if (($chart['time_accuracy'] ?? null) === 'unknown') {
                $notes[] = __('pdf.notes.synastry_unknown', ['name' => $name]);
            } elseif (($chart['time_accuracy'] ?? null) === 'approximate') {
                $notes[] = __('pdf.notes.synastry_approximate', ['name' => $name]);
            }
        }

        return $this->document('synastry', $client->workspace, $user, [
            'title' => __('pdf.titles.synastry'),
            'subtitle' => __('pdf.subtitles.synastry', ['other' => $otherName, 'client' => $clientName]),
            'people' => $people,
            'wheel' => $this->wheel()->render(
                $clientChart,
                $outer,
                array_map(fn (array $c) => ['type' => $c['type'], 'orb' => $c['orb'], 'from' => $theirs[$c['a']], 'to' => $ours[$c['b']]], $contacts),
            ),
            'wheelNote' => __('pdf.wheel_notes.synastry', ['other' => $otherName, 'client' => $clientName]),
            'notes' => $notes,
            'method' => $this->method($clientChart),
            'synastry' => [
                'contacts' => $data['contacts'],
                'contactsHint' => __('pdf.synastry.contacts_hint', ['other' => $otherName, 'client' => $clientName]),
                'overlays' => [
                    $this->overlay($otherChart, $clientChart, $data['overlays']['other_in_client'], $otherName, $clientName),
                    $this->overlay($clientChart, $otherChart, $data['overlays']['client_in_other'], $clientName, $otherName),
                ],
            ],
            'engine' => $clientChart['engine'] ?? null,
        ], [$clientName, $otherName, __('pdf.file.synastry')]);
    }

    /**
     * The HTML of a document, before dompdf: tests read it, and it is what
     * render() turns into pages.
     */
    public function html(string $kind, Workspace $workspace, User $user, array $data): string
    {
        $zone = $user->timezone ?: 'UTC';

        return view('pdf.chart', [
            'kind' => $kind,
            'text' => $this->text,
            'practice' => $workspace->display_name ?: $workspace->name,
            'logo' => PracticeLogo::dataUri($workspace),
            'accent' => PdfPalette::accent($workspace->brand_color),
            'palette' => PdfPalette::DAY,
            'prepared' => CarbonImmutable::now($zone)->translatedFormat('j F Y'),
            'wheel' => 'data:image/svg+xml;base64,'.base64_encode($data['wheel']),
        ] + $data)->render();
    }

    /**
     * dompdf on the HTML: A4, DejaVu Sans, nothing remote. Page numbers are
     * written onto every page afterwards (CSS counter(pages) stays 0 in dompdf).
     */
    public static function render(string $html): string
    {
        $cache = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($cache);

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([self::fontDir()]);
        $options->setFontCache($cache);
        $options->setTempDir($cache);
        $options->setDefaultFont('DejaVu Sans');
        $options->setDefaultPaperSize('a4');
        $options->setDefaultPaperOrientation('portrait');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        $words = __('pdf.footer.page');
        [$red, $green, $blue] = sscanf(PdfPalette::color('ink-3'), '#%02x%02x%02x');
        $dompdf->getCanvas()->page_script(function (int $page, int $pages, Canvas $canvas, FontMetrics $metrics) use ($words, $red, $green, $blue) {
            $text = strtr($words, [':pages' => (string) $pages, ':page' => (string) $page]);
            $font = $metrics->getFont('DejaVu Sans');
            $width = $metrics->getTextWidth($text, $font, 7);
            // On the footer's line: 14 mm from the right edge, as high as the footer's text.
            $canvas->text(
                $canvas->get_width() - self::MM * 14 - $width,
                $canvas->get_height() - self::MM * 10.6,
                $text, $font, 7, [$red / 255, $green / 255, $blue / 255],
            );
        });

        return (string) $dompdf->output();
    }

    /** dompdf's bundled fonts: DejaVu has every sign, planet, Chiron and ℞. */
    public static function fontDir(): string
    {
        return base_path('vendor/dompdf/dompdf/lib/fonts');
    }

    /** "ana-petrovic-natal-chart.pdf" — ASCII, so every browser saves it under that name. */
    public static function fileName(array $parts): string
    {
        $slug = Str::slug(implode(' ', array_filter($parts)));

        return ($slug !== '' ? $slug : 'chart').'.pdf';
    }

    private function document(string $kind, Workspace $workspace, User $user, array $data, array $fileParts): Response
    {
        $pdf = self::render($this->html($kind, $workspace, $user, $data));
        $name = self::fileName($fileParts);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function wheel(): ChartWheelSvg
    {
        return new ChartWheelSvg(
            __('pdf.angle_abbr'),
            self::fontDir().'/DejaVuSans',
            self::fontDir().'/DejaVuSansMono',
        );
    }

    /** @return array{name: string, birth: ?array} */
    private function person(Client|RelatedPerson $subject): array
    {
        $subject->loadMissing('birthDetails');

        return [
            'name' => $subject->fullName(),
            'birth' => $subject->birthDetails ? $this->text->birth($subject->birthDetails) : null,
        ];
    }

    /** What the chart was drawn with: zodiac and house system. */
    private function method(array $chart, ?string $houseSystem = null): array
    {
        $system = $houseSystem ?? ($chart['houses']['system'] ?? null);

        return array_values(array_filter([
            $this->text->zodiac($chart['zodiac_mode'] ?? 'tropical', $chart['ayanamsa'] ?? null),
            $system ? __('pdf.house_system', ['system' => $this->text->houseSystem($system)]) : null,
        ]));
    }

    /** The page's notices for a natal chart (NatalChart.vue). */
    private function chartNotes(array $chart): array
    {
        $notes = [];
        $accuracy = $chart['time_accuracy'] ?? null;

        if (in_array($accuracy, ['unknown', 'approximate', 'rectified'], true)) {
            $notes[] = __('pdf.notes.'.$accuracy);
        }

        $houses = $chart['houses'] ?? null;
        if ($houses && $houses['system'] !== $houses['requested_system']) {
            $notes[] = __('pdf.notes.fallback', [
                'requested' => $this->text->houseSystem($houses['requested_system']),
                'used' => $this->text->houseSystem($houses['system']),
                'latitude' => $this->text->coordinate($chart['location']['latitude'] ?? null, 'lat'),
            ]);
        }

        if (($houses['system'] ?? null) === 'whole_sign' && ! empty($chart['angles'])) {
            $notes[] = __('pdf.notes.whole_sign', ['sign' => $this->text->sign((float) $chart['angles']['asc'])['name']]);
        }

        return $notes;
    }

    /** Positions (with the Ascendant and Midheaven), cusps and aspects of one chart. */
    private function chartTables(array $chart, ?string $positionsTitle = null, ?string $aspectsTitle = null): array
    {
        $aspects = $chart['aspects'] ?? null;
        if (is_array($aspects)) {
            usort($aspects, fn (array $a, array $b) => $a['orb'] <=> $b['orb']);
        }

        return [
            'positionsTitle' => $positionsTitle ?? __('pdf.positions.title'),
            'aspectsTitle' => $aspectsTitle ?? __('pdf.aspects_table.title'),
            'positions' => $this->positionRows($chart),
            'hasHouses' => ! empty($chart['houses']),
            'cusps' => $chart['houses']['cusps'] ?? null,
            'aspects' => $aspects,
        ];
    }

    /**
     * Rows for a positions table: every body, the Moon as a span without a
     * birth time, then the Ascendant and Midheaven.
     *
     * @return list<array{key: string, longitude: ?float, range: ?array, house: ?int, retrograde: bool}>
     */
    private function positionRows(array $chart, ?array $houses = null): array
    {
        $rows = [];
        foreach ($chart['positions'] ?? [] as $position) {
            $rows[] = [
                'key' => $position['body'],
                'longitude' => (float) $position['longitude'],
                'range' => $position['body'] === 'moon' ? ($chart['moon_range'] ?? null) : null,
                'house' => $houses !== null ? ($houses[$position['body']] ?? null) : ($position['house'] ?? null),
                'retrograde' => (bool) ($position['retrograde'] ?? false),
            ];
        }

        foreach (['asc', 'mc'] as $key) {
            if (isset($chart['angles'][$key])) {
                $longitude = (float) $chart['angles'][$key];
                $rows[] = [
                    'key' => $key,
                    'longitude' => $longitude,
                    'range' => null,
                    'house' => $houses !== null
                        ? ($houses[$key] ?? null)
                        : (! empty($chart['houses']['cusps']) ? Zodiac::houseOf($longitude, $chart['houses']['cusps']) : null),
                    'retrograde' => false,
                ];
            }
        }

        return $rows;
    }

    /** One person's points in the other's houses (SynastryPanel's overlay tables). */
    private function overlay(array $guest, array $host, ?array $houses, string $guestName, string $hostName): array
    {
        return [
            'title' => __('pdf.synastry.overlay', ['name' => $guestName, 'host' => $hostName]),
            'rows' => $this->positionRows($guest, $houses ?? []),
            'hasHouses' => $houses !== null,
            'noHouses' => $houses === null ? __('pdf.synastry.no_houses', ['name' => $hostName]) : null,
        ];
    }

    /** The other person on the outer ring: bodies (the Moon as a span's middle) and their ASC and MC. */
    private function outerPoints(array $chart): array
    {
        $points = [];
        foreach ($chart['positions'] as $position) {
            if ($position['body'] === 'moon' && ! empty($chart['moon_range'])) {
                $from = (float) $chart['moon_range']['from'];
                $to = (float) $chart['moon_range']['to'];
                $position = ['longitude' => Zodiac::normalize($from + Zodiac::normalize($to - $from) / 2), 'range' => compact('from', 'to')] + $position;
            }
            $points[] = $position;
        }

        foreach (['asc', 'mc'] as $key) {
            if (isset($chart['angles'][$key])) {
                $points[] = ['body' => $key, 'longitude' => (float) $chart['angles'][$key], 'retrograde' => false];
            }
        }

        return $points;
    }

    /** @return array<string, float> every body and angle of a chart */
    private function longitudes(array $chart): array
    {
        $points = [];
        foreach ($chart['positions'] ?? [] as $position) {
            $points[$position['body']] = (float) $position['longitude'];
        }
        foreach ($chart['angles'] ?? [] as $key => $value) {
            $points[$key] = (float) $value;
        }

        return $points;
    }
}
