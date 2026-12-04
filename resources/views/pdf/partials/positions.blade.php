{{-- Positions as PositionsTable.vue shows them: point, sign, degree, house, ℞; the Moon as a span without a birth time. --}}
<table class="data">
    <thead><tr>
        <th>{{ __('pdf.positions.point') }}</th>
        <th>{{ __('pdf.positions.sign') }}</th>
        <th>{{ __('pdf.positions.position') }}</th>
        @if ($hasHouses)<th class="num">{{ $houseTitle }}</th>@endif
        <th></th>
    </tr></thead>
    <tbody>
    @foreach ($rows as $row)
        <tr>
            <td style="white-space: nowrap;">@include('pdf.partials.point', ['key' => $row['key'], 'muted' => $row['key'] === 'mean_node'])</td>
            @if ($row['range'])
                @php $from = $text->sign((float) $row['range']['from']); $to = $text->sign((float) $row['range']['to']); @endphp
                <td colspan="2">
                    <span class="mono">{{ $text->degrees((float) $row['range']['from']) }}</span> <span style="color: {{ $from['color'] }};">{{ $from['glyph'] }}</span>
                    – <span class="mono">{{ $text->degrees((float) $row['range']['to']) }}</span> <span style="color: {{ $to['color'] }};">{{ $to['glyph'] }}</span>
                </td>
            @else
                @php $sign = $text->sign((float) $row['longitude']); @endphp
                <td style="white-space: nowrap;"><span style="color: {{ $sign['color'] }};">{{ $sign['glyph'] }}</span> {{ $sign['name'] }}</td>
                <td class="mono" style="white-space: nowrap;">{{ $text->degrees((float) $row['longitude']) }}</td>
            @endif
            @if ($hasHouses)<td class="num mono">{{ $row['house'] }}</td>@endif
            <td class="retro">@if ($row['retrograde'])℞@endif</td>
        </tr>
    @endforeach
    </tbody>
</table>
