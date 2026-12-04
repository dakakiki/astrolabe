<?php

namespace App\Support\ChartPdf;

/**
 * The chart wheel of resources/js/components/ChartWheel.vue as an SVG string
 * for the PDF: the same radii, spreading of crowded glyphs, colours (day
 * theme) and lines, drawn with presentation attributes because dompdf's SVG
 * renderer reads no stylesheets. Text has no tspan and no dominant-baseline
 * there, so a retrograde mark is its own text and glyphs are centred by hand.
 *
 * `$outer` puts another set of positions on an outer ring (transits, another
 * person's chart) and `$contacts` replaces the natal aspects with lines from
 * those positions to the natal points: [{type, orb, from, to}].
 */
final class ChartWheelSvg
{
    /** Ring radii, as in ChartWheel.vue. */
    private const R = [
        'transitOut' => 366,
        'transitGlyph' => 314,
        'out' => 292,
        'sign' => 254,
        'marker' => 247,
        'moonArc' => 244,
        'glyph' => 233,
        'house' => 184,
        'inner' => 158,
    ];

    /** Degrees kept between neighbouring glyphs. */
    private const MIN_GAP = 8.5;

    /** Where a glyph's middle sits above its baseline, as a share of the font size (DejaVu). */
    private const CENTRE = 0.36;

    private float $rotation = 0;

    private float $centre = 320;

    private array $parts = [];

    /**
     * @param  array<string, string>  $angleAbbr  asc|mc|dsc|ic => "ASC" …
     * @param  string  $sans  font for glyphs (a DejaVu Sans path dompdf can open)
     * @param  string  $mono  font for numbers
     */
    public function __construct(
        private readonly array $angleAbbr,
        private readonly string $sans,
        private readonly string $mono,
    ) {}

    /**
     * @param  array<string, mixed>  $chart  ChartResource's shape: positions, houses, angles, aspects, moon_range
     * @param  list<array<string, mixed>>|null  $outer  [{body, longitude, retrograde, range?}]
     * @param  list<array{type: string, orb: float, from: float, to: float}>|null  $contacts
     */
    public function render(array $chart, ?array $outer = null, ?array $contacts = null): string
    {
        $size = $outer !== null ? 800 : 640;
        $this->centre = $size / 2;
        $this->rotation = (float) ($chart['angles']['asc'] ?? 0);
        $this->parts = [];
        $R = self::R;
        $cusps = $chart['houses']['cusps'] ?? null;

        // Rings
        if ($outer !== null) {
            $this->circle($R['transitOut'], ['fill' => 'surface', 'stroke' => 'line', 'stroke-dasharray' => '3 3']);
        }
        $this->circle($R['out'], ['fill' => 'surface-2', 'stroke' => 'line']);
        $this->circle($R['sign'], ['fill' => 'surface', 'stroke' => 'line']);
        if ($cusps) {
            $this->circle($R['house'], ['fill' => 'none', 'stroke' => 'line']);
        }
        $this->circle($R['inner'], ['fill' => 'none', 'stroke' => 'line']);

        // The degree scale: every degree, longer at 5° and 10°; sign boundaries come with the signs.
        for ($degree = 0; $degree < 360; $degree++) {
            if ($degree % 30 !== 0) {
                $length = $degree % 10 === 0 ? 8 : ($degree % 5 === 0 ? 5.5 : 3);
                $this->line($degree, $R['sign'], $R['sign'] + $length, null, ['stroke' => 'ink-4', 'stroke-width' => 0.6, 'stroke-opacity' => 0.55]);
            }
        }

        $i = 0;
        foreach (Zodiac::SIGNS as [$glyph, $element]) {
            $this->line($i * 30, $R['sign'], $R['out'], null, ['stroke' => 'line']);
            $this->text($i * 30 + 15, ($R['out'] + $R['sign']) / 2, $glyph, 18, $element);
            $i++;
        }

        // Houses
        if ($cusps) {
            foreach ($cusps as $index => $cusp) {
                $this->line((float) $cusp, $R['inner'], $R['sign'], null, ['stroke' => 'line']);
                $this->text(Zodiac::houseMiddle($cusps, $index), ($R['inner'] + $R['house']) / 2, (string) ($index + 1), 10, 'ink-4', mono: true);
            }
        }

        // Aspects, or the contacts with the outer ring
        foreach ($this->aspectLines($chart, $contacts) as $line) {
            $style = PdfPalette::aspect($line['type']);
            [$width, $opacity] = match (Zodiac::aspectWeight($line['orb'])) {
                'tight' => [1.7, 0.9],
                'close' => [1.1, 0.7],
                default => [0.8, 0.5],
            };
            $this->line($line['from'], $R['inner'], $R['inner'], $line['to'], array_filter([
                'stroke' => $style['color'],
                'stroke-width' => $width,
                'stroke-opacity' => $opacity,
                'stroke-dasharray' => $style['dash'],
            ]));
        }

        // Angles: inside the sign ring, then a short pointer outside the wheel with the label.
        if (! empty($chart['angles'])) {
            $edge = $outer !== null ? $R['transitOut'] : $R['out'];
            foreach (Zodiac::ANGLES as $key) {
                $main = $key === 'asc' || $key === 'mc';
                $stroke = ['stroke' => $main ? 'ink-2' : 'ink-3', 'stroke-width' => $main ? 1.8 : 1.2];
                $at = (float) $chart['angles'][$key];
                $this->line($at, $R['inner'], $R['sign'], null, $stroke);
                $this->line($at, $edge, $edge + 9, null, $stroke);
                $this->text($at, $edge + 18, $this->angleAbbr[$key] ?? strtoupper($key), 11, $main ? 'ink' : 'ink-3', mono: true, bold: $main);
            }
        }

        // The Moon's span without a birth time
        $moonMiddle = null;
        if (! empty($chart['moon_range'])) {
            $from = (float) $chart['moon_range']['from'];
            $to = (float) $chart['moon_range']['to'];
            $this->parts[] = sprintf(
                '<path d="%s" fill="none" stroke="%s" stroke-width="4" stroke-linecap="round" stroke-opacity="0.6"/>',
                $this->arc($from, $to, $R['moonArc']),
                PdfPalette::color('brass'),
            );
            $moonMiddle = Zodiac::normalize($from + Zodiac::normalize($to - $from) / 2);
        }

        $this->bodies($chart['positions'] ?? [], $moonMiddle);

        if ($outer !== null) {
            $this->outerBodies($outer);
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%1$d" viewBox="0 0 %1$d %1$d">%2$s</svg>',
            $size,
            implode('', $this->parts),
        );
    }

    /** The natal bodies: glyph, degree and ℞, a marker at the true degree and a leader where moved aside. */
    private function bodies(array $positions, ?float $moonMiddle): void
    {
        $R = self::R;
        // The mean node would sit on top of the true node; it stays in the table.
        $shown = array_values(array_filter($positions, fn (array $p) => $p['body'] !== 'mean_node'));
        foreach ($shown as &$position) {
            $position['at'] = $position['body'] === 'moon' && $moonMiddle !== null ? $moonMiddle : (float) $position['longitude'];
        }
        unset($position);

        $display = Zodiac::spread(array_map(fn (array $p) => ['key' => $p['body'], 'longitude' => $p['at']], $shown), self::MIN_GAP);

        foreach ($shown as $position) {
            $where = $display[$position['body']];
            $this->line($position['at'], $R['sign'], $R['marker'], null, ['stroke' => 'ink-2', 'stroke-width' => 1.2]);
            if ($this->moved($where, $position['at'])) {
                $this->line($position['at'], $R['marker'], $R['glyph'] + 12, $where, ['stroke' => 'ink-4', 'stroke-width' => 0.6]);
            }
            $this->text($where, $R['glyph'], Zodiac::BODY_GLYPHS[$position['body']] ?? '?', 19, 'ink');

            $isRange = $position['body'] === 'moon' && $moonMiddle !== null;
            if (! $isRange) {
                $this->degree($where, $this->degreeRadius($where), Zodiac::degrees((float) $position['longitude']), (bool) ($position['retrograde'] ?? false));
            }
        }
    }

    /** The positions on the outer ring, in the link colour; another person's angles as ASC / MC. */
    private function outerBodies(array $outer): void
    {
        $R = self::R;
        $shown = array_values(array_filter($outer, fn (array $p) => $p['body'] !== 'mean_node'));
        $display = Zodiac::spread(array_map(fn (array $p) => ['key' => $p['body'], 'longitude' => (float) $p['longitude']], $shown), self::MIN_GAP);

        foreach ($shown as $position) {
            $where = $display[$position['body']];
            $longitude = (float) $position['longitude'];
            $isAngle = ! isset(Zodiac::BODY_GLYPHS[$position['body']]);

            $this->line($longitude, $R['out'], $R['out'] + 7, null, ['stroke' => 'link', 'stroke-width' => 1.2]);
            if ($this->moved($where, $longitude)) {
                $this->line($longitude, $R['out'] + 7, $R['transitGlyph'] - 11, $where, ['stroke' => 'ink-4', 'stroke-width' => 0.6]);
            }
            $isAngle
                ? $this->text($where, $R['transitGlyph'], $this->angleAbbr[$position['body']] ?? strtoupper($position['body']), 11, 'link', mono: true, bold: true)
                : $this->text($where, $R['transitGlyph'], Zodiac::BODY_GLYPHS[$position['body']], 19, 'link');

            $label = ! empty($position['range']) ? '≈' : Zodiac::degrees($longitude);
            $this->degree($where, $this->transitDegreeRadius($where), $label, (bool) ($position['retrograde'] ?? false));
        }
    }

    /** @return list<array{type: string, orb: float, from: float, to: float}> */
    private function aspectLines(array $chart, ?array $contacts): array
    {
        if ($contacts !== null) {
            return array_map(fn (array $c) => [
                'type' => $c['type'], 'orb' => (float) $c['orb'], 'from' => (float) $c['from'], 'to' => (float) $c['to'],
            ], $contacts);
        }

        $longitudes = [];
        foreach ($chart['positions'] ?? [] as $position) {
            $longitudes[$position['body']] = (float) $position['longitude'];
        }
        foreach ($chart['angles'] ?? [] as $key => $value) {
            $longitudes[$key] = (float) $value;
        }

        $lines = [];
        foreach ($chart['aspects'] ?? [] as $aspect) {
            if (isset($longitudes[$aspect['a']], $longitudes[$aspect['b']])) {
                $lines[] = ['type' => $aspect['type'], 'orb' => (float) $aspect['orb'], 'from' => $longitudes[$aspect['a']], 'to' => $longitudes[$aspect['b']]];
            }
        }

        return $lines;
    }

    /** Degree label with the retrograde mark after it (its own text: no tspan in dompdf). */
    private function degree(float $longitude, float $radius, string $label, bool $retrograde): void
    {
        if (! $retrograde) {
            $this->text($longitude, $radius, $label, 9.5, 'ink-3', mono: true);

            return;
        }

        // Label and mark centred together, as the page's tspan does: DejaVu Sans Mono is 0.602 em a
        // character, ℞ in DejaVu Sans about 0.75 em, with a space between.
        $size = 9.5;
        $labelWidth = mb_strlen($label) * 0.602 * $size;
        $gap = 0.3 * $size;
        [$x, $y] = $this->at($longitude, $radius);
        $start = $x - ($labelWidth + $gap + 0.75 * $size) / 2;

        $this->parts[] = $this->textTag($start, $y, $label, $size, 'ink-3', true, false);
        $this->parts[] = $this->textTag($start + $labelWidth + $gap, $y, '℞', $size, 'brass', false, false);
    }

    /** The degree label sits inside its glyph, with more room along the radius at the wheel's sides. */
    private function degreeRadius(float $longitude): float
    {
        return self::R['glyph'] - 17 - 13 * abs(cos($this->theta($longitude)));
    }

    /** An outer degree label sits outside its glyph, with the same extra room at the sides. */
    private function transitDegreeRadius(float $longitude): float
    {
        return self::R['transitGlyph'] + 18 + 13 * abs(cos($this->theta($longitude)));
    }

    private function moved(float $where, float $true): bool
    {
        return abs(Zodiac::normalize($where - $true + 180) - 180) > 0.5;
    }

    private function theta(float $longitude): float
    {
        return deg2rad(180 + $longitude - $this->rotation);
    }

    /** Screen point of a longitude: the zodiac runs anticlockwise, SVG's y axis points down. */
    private function at(float $longitude, float $radius): array
    {
        $theta = $this->theta($longitude);

        return [$this->centre + $radius * cos($theta), $this->centre - $radius * sin($theta)];
    }

    private function circle(float $radius, array $attributes): void
    {
        $this->parts[] = sprintf('<circle cx="%s" cy="%s" r="%s"%s/>', $this->n($this->centre), $this->n($this->centre), $this->n($radius), $this->attributes($attributes + ['stroke-width' => 1]));
    }

    private function line(float $longitude, float $from, float $to, ?float $toLongitude, array $attributes): void
    {
        [$x1, $y1] = $this->at($longitude, $from);
        [$x2, $y2] = $this->at($toLongitude ?? $longitude, $to);

        $this->parts[] = sprintf(
            '<line x1="%s" y1="%s" x2="%s" y2="%s"%s/>',
            $this->n($x1), $this->n($y1), $this->n($x2), $this->n($y2),
            $this->attributes($attributes + ['stroke-width' => 1]),
        );
    }

    /** An SVG arc along the zodiac in the direction of the signs (anticlockwise on screen: sweep 0). */
    private function arc(float $from, float $to, float $radius): string
    {
        $span = Zodiac::normalize($to - $from);
        [$x1, $y1] = $this->at($from, $radius);
        [$x2, $y2] = $this->at($to, $radius);

        return sprintf('M %s %s A %s %s 0 %d 0 %s %s', $this->n($x1), $this->n($y1), $radius, $radius, $span > 180 ? 1 : 0, $this->n($x2), $this->n($y2));
    }

    private function text(float $longitude, float $radius, string $text, float $size, string $color, bool $mono = false, bool $bold = false): void
    {
        [$x, $y] = $this->at($longitude, $radius);
        $this->parts[] = $this->textTag($x, $y, $text, $size, $color, $mono, $bold, 'middle');
    }

    private function textTag(float $x, float $y, string $text, float $size, string $color, bool $mono, bool $bold, string $anchor = 'start'): string
    {
        $font = ($mono ? $this->mono : $this->sans).($bold ? '-Bold' : '');

        return sprintf(
            '<text x="%s" y="%s" font-family="%s" font-size="%s" fill="%s" text-anchor="%s">%s</text>',
            $this->n($x),
            $this->n($y + self::CENTRE * $size),
            htmlspecialchars($font, ENT_XML1 | ENT_QUOTES),
            $size,
            $this->paint($color),
            $anchor,
            htmlspecialchars($text, ENT_XML1 | ENT_QUOTES),
        );
    }

    private function attributes(array $attributes): string
    {
        $out = '';
        foreach ($attributes as $name => $value) {
            if (in_array($name, ['fill', 'stroke'], true)) {
                $value = $value === 'none' ? 'none' : $this->paint($value);
            }
            $out .= sprintf(' %s="%s"', $name, htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES));
        }

        return $out;
    }

    /** A token name ("ink-2", "fire") or a colour as it is. */
    private function paint(string $color): string
    {
        return PdfPalette::DAY[$color] ?? $color;
    }

    private function n(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
