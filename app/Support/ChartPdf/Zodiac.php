<?php

namespace App\Support\ChartPdf;

/**
 * Zodiac arithmetic and glyphs for the chart PDF — the server's copy of
 * resources/js/lib/zodiac.js and the geometry of resources/js/lib/chart.js, so
 * the PDF says and draws exactly what the page does. Pure and static.
 */
final class Zodiac
{
    /** Sign key => [glyph, element], from 0° Aries on. */
    public const SIGNS = [
        'aries' => ['♈', 'fire'],
        'taurus' => ['♉', 'earth'],
        'gemini' => ['♊', 'air'],
        'cancer' => ['♋', 'water'],
        'leo' => ['♌', 'fire'],
        'virgo' => ['♍', 'earth'],
        'libra' => ['♎', 'air'],
        'scorpio' => ['♏', 'water'],
        'sagittarius' => ['♐', 'fire'],
        'capricorn' => ['♑', 'earth'],
        'aquarius' => ['♒', 'air'],
        'pisces' => ['♓', 'water'],
    ];

    public const BODY_GLYPHS = [
        'sun' => '☉',
        'moon' => '☽',
        'mercury' => '☿',
        'venus' => '♀',
        'mars' => '♂',
        'jupiter' => '♃',
        'saturn' => '♄',
        'uranus' => '♅',
        'neptune' => '♆',
        'pluto' => '♇',
        'chiron' => '⚷',
        'true_node' => '☊',
        'mean_node' => '☊',
    ];

    /** Aspect types by angle, as the legend lists them (lib/chart.js ASPECT_ORDER). */
    public const ASPECT_ORDER = [
        'conjunction', 'semisextile', 'semisquare', 'sextile', 'square',
        'trine', 'sesquisquare', 'quincunx', 'opposition',
    ];

    public const ANGLES = ['asc', 'mc', 'dsc', 'ic'];

    public static function normalize(float $degrees): float
    {
        $d = fmod($degrees, 360.0);

        return $d < 0 ? $d + 360.0 : $d;
    }

    /**
     * Sign key, whole degrees and whole minutes of a longitude. Minutes are
     * truncated, never rounded: 29°59.7′ stays in its sign.
     *
     * @return array{sign: string, degree: int, minute: int}
     */
    public static function split(float $longitude): array
    {
        $totalMinutes = (int) floor(self::normalize($longitude) * 60 + 1e-9);
        $sign = intdiv($totalMinutes, 1800) % 12;
        $inSign = $totalMinutes - intdiv($totalMinutes, 1800) * 1800;

        return ['sign' => array_keys(self::SIGNS)[$sign], 'degree' => intdiv($inSign, 60), 'minute' => $inSign % 60];
    }

    /** "22°57′" within the sign. */
    public static function degrees(float $longitude): string
    {
        $parts = self::split($longitude);

        return sprintf('%d°%02d′', $parts['degree'], $parts['minute']);
    }

    public static function signOf(float $longitude): string
    {
        return self::split($longitude)['sign'];
    }

    /** An orb as degrees and whole minutes, truncated: "2°34′". */
    public static function orb(float $orb): string
    {
        $minutes = (int) floor($orb * 60 + 1e-9);

        return sprintf('%d°%02d′', intdiv($minutes, 60), $minutes % 60);
    }

    /** The house middle: halfway from its cusp to the next one, across 0° Aries if needed. */
    public static function houseMiddle(array $cusps, int $index): float
    {
        $from = (float) $cusps[$index];
        $to = (float) $cusps[($index + 1) % 12];

        return self::normalize($from + self::normalize($to - $from) / 2);
    }

    /** The house (1–12) a longitude falls in: from a cusp up to, not including, the next. */
    public static function houseOf(float $longitude, array $cusps): int
    {
        $at = self::normalize($longitude);

        for ($i = 0; $i < 12; $i++) {
            if (self::normalize($at - $cusps[$i]) < self::normalize($cusps[($i + 1) % 12] - $cusps[$i])) {
                return $i + 1;
            }
        }

        return 1;
    }

    /** Stroke weight for an aspect line: the tighter the aspect, the stronger the line. */
    public static function aspectWeight(float $orb): string
    {
        return match (true) {
            $orb < 1 => 'tight',
            $orb < 3 => 'close',
            default => 'wide',
        };
    }

    /**
     * Display longitudes that keep glyphs at least `$minGap` degrees apart
     * (lib/chart.js spread): points closer than that form a cluster laid out
     * evenly around the mean of their true positions; clusters that then touch
     * merge. The circle is opened at its widest gap.
     *
     * @param  list<array{key: string, longitude: float}>  $points
     * @return array<string, float> key => display longitude
     */
    public static function spread(array $points, float $minGap): array
    {
        $n = count($points);
        if ($n === 0) {
            return [];
        }

        $sorted = array_map(fn (array $point) => ['key' => $point['key'], 'longitude' => self::normalize($point['longitude'])], $points);
        usort($sorted, fn (array $a, array $b) => $a['longitude'] <=> $b['longitude']);

        $cut = 0;
        $widest = -1.0;
        foreach ($sorted as $i => $point) {
            $next = $sorted[($i + 1) % $n];
            $gap = self::normalize($next['longitude'] - $point['longitude']);
            if ($gap == 0.0) {
                $gap = $n === 1 ? 360.0 : 0.0;
            }
            if ($gap > $widest) {
                $widest = $gap;
                $cut = ($i + 1) % $n;
            }
        }

        $base = $sorted[$cut]['longitude'];
        $line = array_map(
            fn (array $point) => [
                'key' => $point['key'],
                'position' => $point['longitude'] < $base ? $point['longitude'] + 360 : $point['longitude'],
            ],
            [...array_slice($sorted, $cut), ...array_slice($sorted, 0, $cut)],
        );

        $clusters = array_map(fn (array $point) => ['keys' => [$point['key']], 'sum' => $point['position']], $line);
        $start = fn (array $cluster) => $cluster['sum'] / count($cluster['keys']) - ((count($cluster['keys']) - 1) * $minGap) / 2;
        $end = fn (array $cluster) => $start($cluster) + (count($cluster['keys']) - 1) * $minGap;

        do {
            $merged = false;
            for ($i = 0; $i < count($clusters) - 1; $i++) {
                if ($start($clusters[$i + 1]) - $end($clusters[$i]) < $minGap - 1e-9) {
                    [$a, $b] = [$clusters[$i], $clusters[$i + 1]];
                    array_splice($clusters, $i, 2, [['keys' => [...$a['keys'], ...$b['keys']], 'sum' => $a['sum'] + $b['sum']]]);
                    $merged = true;
                    break;
                }
            }
        } while ($merged);

        $display = [];
        foreach ($clusters as $cluster) {
            foreach ($cluster['keys'] as $i => $key) {
                $display[$key] = self::normalize($start($cluster) + $i * $minGap);
            }
        }

        return $display;
    }
}
