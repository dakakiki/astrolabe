<?php

namespace App\Support\ChartPdf;

use App\Models\BirthDetails;

/**
 * Words and symbols for the chart PDF's tables, from lang/en/pdf.php: what the
 * page's PositionsTable, HouseCuspsTable and AspectsTable say, for dompdf.
 */
final class ChartPdfText
{
    /** A body's or an angle's name. */
    public function point(string $key): string
    {
        return in_array($key, Zodiac::ANGLES, true) || $key === 'vertex'
            ? __('pdf.angles.'.$key)
            : __('pdf.bodies.'.$key);
    }

    /** A body's glyph, or an angle's abbreviation. */
    public function glyph(string $key): string
    {
        return Zodiac::BODY_GLYPHS[$key] ?? __('pdf.angle_abbr.'.$key);
    }

    public function isAngle(string $key): bool
    {
        return ! isset(Zodiac::BODY_GLYPHS[$key]);
    }

    /** @return array{glyph: string, name: string, color: string} */
    public function sign(float $longitude): array
    {
        $key = Zodiac::signOf($longitude);
        [$glyph, $element] = Zodiac::SIGNS[$key];

        return ['glyph' => $glyph, 'name' => __('pdf.signs.'.$key), 'color' => PdfPalette::color($element)];
    }

    public function degrees(float $longitude): string
    {
        return Zodiac::degrees($longitude);
    }

    /** "22°57′ Cancer". */
    public function longitude(float $longitude): string
    {
        return Zodiac::degrees($longitude).' '.__('pdf.signs.'.Zodiac::signOf($longitude));
    }

    public function aspect(string $type): string
    {
        return __('pdf.aspects.'.$type);
    }

    public function aspectColor(string $type): string
    {
        return PdfPalette::aspect($type)['color'];
    }

    public function orb(float $orb): string
    {
        return Zodiac::orb($orb);
    }

    public function houseSystem(?string $system): string
    {
        return $system ? __('pdf.house_systems.'.$system) : '';
    }

    public function zodiac(string $mode, ?string $ayanamsa): string
    {
        return $mode === 'sidereal'
            ? __('pdf.sidereal', ['ayanamsa' => $ayanamsa ? __('pdf.ayanamsas.'.$ayanamsa) : ''])
            : __('pdf.tropical');
    }

    /** "44°49′N", rounded to whole minutes as on the page (lib/format.js formatCoordinate). */
    public function coordinate(?float $value, string $axis): string
    {
        if ($value === null) {
            return '';
        }

        $hemisphere = $axis === 'lat' ? ($value >= 0 ? 'N' : 'S') : ($value >= 0 ? 'E' : 'W');
        $absolute = abs($value);
        $degrees = (int) floor($absolute);
        $minutes = (int) round(($absolute - $degrees) * 60);

        if ($minutes === 60) {
            $degrees++;
            $minutes = 0;
        }

        return sprintf('%d°%02d′%s', $degrees, $minutes, $hemisphere);
    }

    /**
     * The birth data as the PDF's header shows it: date and time as entered,
     * how sure the time is, place, coordinates and zone.
     *
     * @return array{date: string, time: ?string, accuracy: string, place: ?string, coordinates: string, zone: ?string}
     */
    public function birth(BirthDetails $birth): array
    {
        $hasTime = $birth->time_accuracy->hasTime() && $birth->birth_time !== null;

        return [
            'date' => $birth->birth_date?->translatedFormat('j F Y') ?? '',
            'time' => $hasTime ? substr((string) $birth->birth_time, 0, 5) : null,
            'accuracy' => __('pdf.time_accuracy.'.$birth->time_accuracy->value),
            'place' => $birth->birth_place,
            'coordinates' => trim($this->coordinate($birth->latitude, 'lat').' '.$this->coordinate($birth->longitude, 'lon')),
            'zone' => $birth->birth_timezone,
        ];
    }
}
