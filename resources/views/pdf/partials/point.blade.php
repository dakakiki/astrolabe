{{-- A point as the app writes it: its glyph (the angles as small bold letters) and its name. --}}
<span class="{{ $text->isAngle($key) ? 'angle-glyph' : 'glyph' }}">{{ $text->glyph($key) }}</span> <span @if ($muted ?? false) class="muted" @endif>{{ $text->point($key) }}</span>
