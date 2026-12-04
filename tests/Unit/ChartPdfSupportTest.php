<?php

namespace Tests\Unit;

use App\Support\ChartPdf\ChartPdf;
use App\Support\ChartPdf\PdfPalette;
use App\Support\ChartPdf\Zodiac;
use Tests\TestCase;

/**
 * What the chart PDF copies from the SPA, because dompdf can read neither JavaScript nor CSS
 * variables: the names (en.json), the day theme's colours (tokens.css), the aspect styles
 * (components.css) and the way lib/zodiac.js and lib/chart.js write and lay out points.
 */
class ChartPdfSupportTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function spa(): array
    {
        return json_decode((string) file_get_contents(base_path('resources/js/i18n/locales/en.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_names_are_the_spas(): void
    {
        $spa = self::spa();

        foreach ([
            'bodies' => $spa['bodies'],
            'signs' => $spa['signs'],
            'aspects' => $spa['aspectTypes'],
            'angles' => $spa['chart']['angles'],
            'angle_abbr' => $spa['chart']['angleAbbr'],
            'house_systems' => $spa['houseSystems'],
            'ayanamsas' => $spa['ayanamsas'],
        ] as $key => $names) {
            $this->assertSame($names, __('pdf.'.$key), "pdf.{$key}");
        }

        // Every point and aspect the PDF draws has a glyph or a name.
        $this->assertSame(array_keys($spa['bodies']), array_keys(Zodiac::BODY_GLYPHS));
        $this->assertSame(array_keys($spa['signs']), array_keys(Zodiac::SIGNS));
        $this->assertEqualsCanonicalizing(array_keys($spa['aspectTypes']), Zodiac::ASPECT_ORDER);
    }

    public function test_the_palette_is_the_day_theme(): void
    {
        $css = (string) file_get_contents(base_path('resources/css/tokens.css'));
        $this->assertSame(1, preg_match("/:root\\[data-theme='day'\\]\\s*\\{(.*?)\\n\\}/s", $css, $day));

        foreach (PdfPalette::DAY as $token => $colour) {
            $this->assertSame(1, preg_match('/--'.preg_quote($token, '/').':\s*(#[0-9a-f]{6});/i', $day[1], $match), $token);
            $this->assertSame(strtolower($match[1]), $colour, $token);
        }
    }

    public function test_the_aspect_lines_are_styled_as_in_the_app(): void
    {
        $css = (string) file_get_contents(base_path('resources/css/components.css'));

        foreach (PdfPalette::ASPECTS as $type => [$token, $dash]) {
            $this->assertSame(1, preg_match('/\.asp-'.$type.'\b[^{]*\{([^}]*)\}/', $css, $rule), $type);
            $this->assertStringContainsString("--asp: var(--{$token});", $rule[1], $type);

            if ($dash === null) {
                $this->assertStringNotContainsString('--asp-dash', $rule[1], $type);
            } else {
                $this->assertStringContainsString("--asp-dash: {$dash};", $rule[1], $type);
            }
        }
    }

    public function test_degrees_and_orbs_are_written_as_on_the_page(): void
    {
        $this->assertSame('22°57′', Zodiac::degrees(22.95));
        // Minutes are cut, not rounded: 29°59.7′ Aries stays in Aries.
        $this->assertSame(['sign' => 'aries', 'degree' => 29, 'minute' => 59], Zodiac::split(29.995));
        $this->assertSame('taurus', Zodiac::signOf(30.0));
        $this->assertSame('pisces', Zodiac::signOf(-0.5));
        $this->assertSame('0°30′', Zodiac::orb(0.5));
        $this->assertSame('2°34′', Zodiac::orb(2.5699));

        $cusps = [350, 20, 50, 80, 110, 140, 170, 200, 230, 260, 290, 320];
        $this->assertSame(1, Zodiac::houseOf(355, $cusps));
        $this->assertSame(1, Zodiac::houseOf(5, $cusps));
        $this->assertSame(2, Zodiac::houseOf(20, $cusps));
        $this->assertSame(12, Zodiac::houseOf(349.9, $cusps));
        $this->assertEqualsWithDelta(5.0, Zodiac::houseMiddle($cusps, 0), 1e-9);

        $this->assertSame('tight', Zodiac::aspectWeight(0.5));
        $this->assertSame('close', Zodiac::aspectWeight(2.0));
        $this->assertSame('wide', Zodiac::aspectWeight(5.0));
    }

    public function test_glyphs_close_together_are_spread_apart_around_their_middle(): void
    {
        $spread = Zodiac::spread([
            ['key' => 'sun', 'longitude' => 100.0],
            ['key' => 'mercury', 'longitude' => 102.0],
            ['key' => 'venus', 'longitude' => 359.0],
            ['key' => 'mars', 'longitude' => 1.0],
            ['key' => 'saturn', 'longitude' => 200.0],
        ], 8.0);

        // Sun and Mercury, 2° apart, around their middle 101°; Venus and Mars across 0° Aries.
        $this->assertEqualsWithDelta(97.0, $spread['sun'], 1e-9);
        $this->assertEqualsWithDelta(105.0, $spread['mercury'], 1e-9);
        $this->assertEqualsWithDelta(8.0, Zodiac::normalize($spread['mars'] - $spread['venus']), 1e-9);
        $this->assertEqualsWithDelta(0.0, Zodiac::normalize($spread['venus'] + 4.0), 1e-9);
        // Alone, Saturn stays where it is.
        $this->assertEqualsWithDelta(200.0, $spread['saturn'], 1e-9);
    }

    public function test_the_accent_and_the_file_name(): void
    {
        $this->assertSame('#aa3300', PdfPalette::accent('#AA3300'));
        $this->assertSame(PdfPalette::DAY['brand'], PdfPalette::accent(null));
        $this->assertSame(PdfPalette::DAY['brand'], PdfPalette::accent('red; background: url(x)'));

        $this->assertSame('ana-petrovic-natal-chart.pdf', ChartPdf::fileName(['Ana Petrović', 'natal-chart']));
        $this->assertSame('chart.pdf', ChartPdf::fileName(['', null]));
    }
}
