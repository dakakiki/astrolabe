{{-- Aspects (or synastry contacts) from the tightest: the two points, the aspect in its line colour, the orb, the motion. --}}
@php $motion = $motion ?? true; @endphp
<table class="data">
    <thead><tr>
        <th>{{ __('pdf.aspects_table.between') }}</th>
        <th>{{ __('pdf.aspects_table.aspect') }}</th>
        <th class="num">{{ __('pdf.aspects_table.orb') }}</th>
        @if ($motion)<th>{{ __('pdf.aspects_table.motion') }}</th>@endif
    </tr></thead>
    <tbody>
    @foreach ($aspects as $aspect)
        <tr class="keep">
            <td>@include('pdf.partials.point', ['key' => $aspect['a']]) <span class="muted">·</span> @include('pdf.partials.point', ['key' => $aspect['b']])</td>
            <td style="color: {{ $text->aspectColor($aspect['type']) }};">{{ $text->aspect($aspect['type']) }}</td>
            <td class="num mono">{{ $text->orb((float) $aspect['orb']) }}</td>
            @if ($motion)<td class="muted">{{ ($aspect['applying'] ?? null) === null ? '' : __($aspect['applying'] ? 'pdf.aspects_table.applying' : 'pdf.aspects_table.separating') }}</td>@endif
        </tr>
    @endforeach
    </tbody>
</table>
