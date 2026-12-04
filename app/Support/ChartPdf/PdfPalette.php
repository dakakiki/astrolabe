<?php

namespace App\Support\ChartPdf;

/**
 * The colours of the chart PDF: paper takes the day theme. A copy of the
 * `:root[data-theme='day']` tokens in resources/css/tokens.css that the PDF
 * uses (dompdf reads no CSS variables); PdfPaletteTest keeps the two equal.
 */
final class PdfPalette
{
    public const DAY = [
        'brand' => '#3b46a8',
        'brand-050' => '#f1f2fd',
        'link' => '#3b46a8',
        'ink' => '#10182b',
        'ink-2' => '#3b475f',
        'ink-3' => '#6b7889',
        'ink-4' => '#9aa5b4',
        'line' => '#dfe3ea',
        'line-soft' => '#eceef3',
        'surface' => '#ffffff',
        'surface-2' => '#f5f7fb',
        'ok' => '#1c7a63',
        'warn' => '#a2701f',
        'danger' => '#a83a52',
        'info' => '#2f5fa8',
        'brass' => '#a2701f',
        'fire' => '#b8503f',
        'earth' => '#57703f',
        'air' => '#3a6b96',
        'water' => '#5a4f96',
    ];

    /** Aspect type => [colour token, dash] — the .asp-* rules in resources/css/components.css. */
    public const ASPECTS = [
        'conjunction' => ['ink-3', null],
        'sextile' => ['ok', '5 3'],
        'square' => ['danger', null],
        'trine' => ['info', null],
        'opposition' => ['danger', '7 3'],
        'quincunx' => ['brass', '2 3'],
        'semisextile' => ['ok', '2 3'],
        'semisquare' => ['warn', '2 3'],
        'sesquisquare' => ['warn', '2 3'],
    ];

    public static function color(string $token): string
    {
        return self::DAY[$token];
    }

    /** The colour and dash of an aspect's line. */
    public static function aspect(string $type): array
    {
        [$token, $dash] = self::ASPECTS[$type] ?? ['ink-3', null];

        return ['color' => self::DAY[$token], 'dash' => $dash];
    }

    /**
     * The practice's brand colour for the PDF's accents, or AstroLabe's. Only
     * "#rrggbb" is accepted, as Settings → Branding stores it.
     */
    public static function accent(?string $brandColor): string
    {
        return is_string($brandColor) && preg_match('/^#[0-9a-fA-F]{6}$/', $brandColor) === 1
            ? strtolower($brandColor)
            : self::DAY['brand'];
    }
}
