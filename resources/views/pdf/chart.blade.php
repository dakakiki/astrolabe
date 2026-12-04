{{--
    The chart PDF (App\Support\ChartPdf\ChartPdf): one template for the natal chart, transits,
    synastry and the composite. dompdf reads CSS 2.1 with tables, no flex or grid, no variables:
    colours come from PdfPalette (the day theme), the practice's colour as the accent.
--}}
@php
    /** @var \App\Support\ChartPdf\ChartPdfText $text */
    $c = $palette;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} — {{ $subtitle }}</title>
    <style>
        @page { margin: 15mm 14mm 18mm 14mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.6pt; color: {{ $c['ink'] }}; line-height: 1.35; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; }
        .muted { color: {{ $c['ink-3'] }}; }
        .footer { position: fixed; bottom: -11mm; left: 0; right: 0; font-size: 7pt; color: {{ $c['ink-3'] }}; border-top: 0.6pt solid {{ $c['line'] }}; padding: 2mm 28mm 0 0; }
        .head { width: 100%; border-bottom: 2.2pt solid {{ $accent }}; padding-bottom: 3mm; margin-bottom: 4mm; }
        .head td { vertical-align: bottom; padding: 0; }
        .head td.brand { width: 52mm; text-align: right; padding-left: 4mm; }
        .practice { font-size: 10pt; font-weight: bold; color: {{ $c['ink-2'] }}; }
        .logo { max-height: 13mm; max-width: 48mm; }
        h1 { font-size: 17pt; margin: 0; color: {{ $c['ink'] }}; font-weight: bold; }
        h1 small { display: block; font-size: 10pt; font-weight: normal; color: {{ $c['ink-2'] }}; margin-top: 1mm; }
        h2 { font-size: 10.5pt; margin: 5mm 0 2mm; color: {{ $c['ink'] }}; }
        .people { width: 100%; margin-bottom: 3mm; }
        .people td { vertical-align: top; padding: 0 4mm 0 0; }
        .person-name { font-size: 10.5pt; font-weight: bold; }
        .method { font-size: 8pt; color: {{ $c['ink-3'] }}; margin-bottom: 2mm; }
        .wheel { text-align: center; margin: 2mm 0 1mm; }
        .wheel img { width: {{ in_array($kind, ['transits', 'synastry'], true) ? '172mm' : '150mm' }}; }
        .wheel-note { text-align: center; font-size: 7.8pt; color: {{ $c['ink-3'] }}; margin-bottom: 2mm; }
        .legend { text-align: center; font-size: 7.6pt; color: {{ $c['ink-2'] }}; margin-bottom: 2mm; }
        .legend span { margin: 0 2.2mm; white-space: nowrap; }
        .swatch { display: inline-block; width: 6mm; height: 0; border-top-width: 1.4pt; border-top-style: solid; vertical-align: middle; margin-right: 1mm; }
        .note { background: {{ $c['surface-2'] }}; border-left: 2pt solid {{ $c['ink-4'] }}; padding: 1.6mm 2.4mm; margin: 1.4mm 0; font-size: 7.8pt; color: {{ $c['ink-2'] }}; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { text-align: left; font-size: 7.4pt; font-weight: bold; color: {{ $c['ink-3'] }}; border-bottom: 0.8pt solid {{ $c['line'] }}; padding: 1.4mm 1.6mm; }
        table.data td { border-bottom: 0.5pt solid {{ $c['line-soft'] }}; padding: 1.1mm 1.6mm; vertical-align: middle; }
        table.data .num { text-align: right; }
        .glyph { font-size: 10.5pt; color: {{ $c['ink-2'] }}; }
        .angle-glyph { font-size: 7.4pt; font-weight: bold; color: {{ $c['ink-2'] }}; }
        .retro { color: {{ $c['warn'] }}; }
        .cols { width: 100%; border-collapse: collapse; }
        .cols > tbody > tr > td { vertical-align: top; width: 50%; padding: 0; }
        .cols > tbody > tr > td.gap { width: 6mm; }
        .hint { font-size: 7.6pt; color: {{ $c['ink-3'] }}; margin-top: 1.5mm; }
        .break { page-break-before: always; }
        .keep { page-break-inside: avoid; }
    </style>
</head>
<body>

<div class="footer">
    {{ __('pdf.footer.prepared', ['practice' => $practice, 'date' => $prepared]) }}@if (! empty($engine['name'])) · {{ __('pdf.footer.engine', ['engine' => $engine['name'], 'version' => $engine['version'] ?? '']) }}@endif
</div>

<table class="head"><tr>
    <td>
        <h1>{{ $title }}<small>{{ $subtitle }}</small></h1>
    </td>
    <td class="brand">
        @if ($logo)
            <img class="logo" src="{{ $logo }}" alt="">
        @else
            <span class="practice">{{ $practice }}</span>
        @endif
    </td>
</tr></table>

<table class="people"><tr>
    @foreach ($people as $person)
        <td>
            <div class="person-name">{{ $person['name'] }}</div>
            @if ($person['birth'])
                <div>{{ __('pdf.birth.born') }} {{ $person['birth']['date'] }}@if ($person['birth']['time']), {{ $person['birth']['time'] }}@endif <span class="muted">({{ $person['birth']['accuracy'] }})</span></div>
                @if ($person['birth']['place'])<div>{{ $person['birth']['place'] }}</div>@endif
                <div class="muted mono" style="font-size: 7.6pt;">{{ $person['birth']['coordinates'] }}@if ($person['birth']['zone']) · {{ $person['birth']['zone'] }}@endif</div>
            @endif
        </td>
    @endforeach
</tr></table>

<div class="method">{{ implode(' · ', $method) }}</div>

<div class="wheel"><img src="{{ $wheel }}" alt=""></div>
@if ($wheelNote)
    <div class="wheel-note">{{ $wheelNote }}</div>
@endif

@php
    $legendTypes = [];
    if (isset($chart['aspects'])) { $legendTypes = array_column($chart['aspects'] ?? [], 'type'); }
    if (isset($transits)) { $legendTypes = array_column($transits['contacts'], 'type'); }
    if (isset($synastry)) { $legendTypes = array_column($synastry['contacts'], 'type'); }
    $legendTypes = array_values(array_filter(\App\Support\ChartPdf\Zodiac::ASPECT_ORDER, fn ($type) => in_array($type, $legendTypes, true)));
@endphp
@if ($legendTypes)
    <div class="legend">
        @foreach ($legendTypes as $type)
            @php $style = \App\Support\ChartPdf\PdfPalette::aspect($type); @endphp
            <span><span class="swatch" style="border-top-color: {{ $style['color'] }}; border-top-style: {{ $style['dash'] ? 'dashed' : 'solid' }};"></span>{{ $text->aspect($type) }}</span>
        @endforeach
    </div>
@endif

@foreach ($notes as $note)
    <div class="note">{{ $note }}</div>
@endforeach

{{-- Natal and composite: positions and cusps side by side, then the aspects --}}
@isset($chart)
    <div class="break"></div>
    <table class="cols"><tr>
        <td>
            <h2>{{ $chart['positionsTitle'] }}</h2>
            @include('pdf.partials.positions', ['rows' => $chart['positions'], 'hasHouses' => $chart['hasHouses'], 'houseTitle' => __('pdf.positions.house')])
        </td>
        <td class="gap"></td>
        <td>
            @if ($chart['cusps'])
                <h2>{{ __('pdf.cusps.title') }}</h2>
                <table class="data">
                    <thead><tr>
                        <th class="num">{{ __('pdf.cusps.house') }}</th>
                        <th>{{ __('pdf.cusps.sign') }}</th>
                        <th>{{ __('pdf.cusps.cusp') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($chart['cusps'] as $index => $cusp)
                        @php $sign = $text->sign((float) $cusp); @endphp
                        <tr>
                            <td class="num mono">{{ $index + 1 }}</td>
                            <td style="white-space: nowrap;"><span style="color: {{ $sign['color'] }};">{{ $sign['glyph'] }}</span> {{ $sign['name'] }}</td>
                            <td class="mono">{{ $text->degrees((float) $cusp) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </td>
    </tr></table>

    @if (is_array($chart['aspects']))
        <h2>{{ $chart['aspectsTitle'] }}</h2>
        @if (count($chart['aspects']))
            @include('pdf.partials.aspects', ['aspects' => $chart['aspects']])
        @else
            <p class="muted">{{ __('pdf.aspects_table.none') }}</p>
        @endif
    @endif
@endisset

{{-- Transits: the contacts with their exact dates, then the planets at the moment --}}
@isset($transits)
    <div class="break"></div>
    <h2>{{ __('pdf.transits.contacts') }}</h2>
    @if (count($transits['contacts']))
        <table class="data">
            <thead><tr>
                <th>{{ __('pdf.transits.transit') }}</th>
                <th>{{ __('pdf.aspects_table.aspect') }}</th>
                <th>{{ __('pdf.transits.natal') }}</th>
                <th class="num">{{ __('pdf.aspects_table.orb') }}</th>
                <th>{{ __('pdf.aspects_table.motion') }}</th>
                <th>{{ __('pdf.transits.exact') }}</th>
            </tr></thead>
            <tbody>
            @foreach ($transits['contacts'] as $contact)
                <tr class="keep">
                    <td>@include('pdf.partials.point', ['key' => $contact['transit']])</td>
                    <td style="color: {{ $text->aspectColor($contact['type']) }};">{{ $text->aspect($contact['type']) }}</td>
                    <td>@include('pdf.partials.point', ['key' => $contact['natal']])</td>
                    <td class="num mono">{{ $text->orb((float) $contact['orb']) }}</td>
                    <td class="muted">{{ $contact['applying'] === null ? '' : __($contact['applying'] ? 'pdf.aspects_table.applying' : 'pdf.aspects_table.separating') }}</td>
                    <td>
                        @if ($contact['exact_dates'] === null)
                            <span class="muted">—</span>
                        @elseif (count($contact['exact_dates']) === 0)
                            <span class="muted">{{ __('pdf.transits.exact_none') }}</span>
                        @else
                            {{ implode(', ', $contact['exact_dates']) }}
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="hint">{{ __('pdf.transits.exact_hint') }}</div>
    @else
        <p class="muted">{{ __('pdf.transits.none') }}</p>
    @endif

    <h2>{{ __('pdf.transits.positions') }}</h2>
    @include('pdf.partials.positions', ['rows' => $transits['positions'], 'hasHouses' => $transits['hasHouses'], 'houseTitle' => __('pdf.transits.natal_house')])
@endisset

{{-- Synastry: the contacts, then each person in the other's houses --}}
@isset($synastry)
    <div class="break"></div>
    <h2>{{ __('pdf.synastry.contacts') }}</h2>
    @if (count($synastry['contacts']))
        @include('pdf.partials.aspects', ['aspects' => $synastry['contacts'], 'motion' => false])
        <div class="hint">{{ $synastry['contactsHint'] }}</div>
    @else
        <p class="muted">{{ __('pdf.synastry.none') }}</p>
    @endif

    <table class="cols"><tr>
        @foreach ($synastry['overlays'] as $i => $overlay)
            @if ($i > 0)<td class="gap"></td>@endif
            <td>
                <h2>{{ $overlay['title'] }}</h2>
                @include('pdf.partials.positions', ['rows' => $overlay['rows'], 'hasHouses' => $overlay['hasHouses'], 'houseTitle' => __('pdf.positions.house')])
                @if ($overlay['noHouses'])<div class="hint">{{ $overlay['noHouses'] }}</div>@endif
            </td>
        @endforeach
    </tr></table>
@endisset

</body>
</html>
