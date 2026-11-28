@props(['values'])
@php
    $low = min($values);
    $spread = max($values) - $low;
    $points = collect($values)->map(fn ($value, $i) => round($i * 83 / max(count($values)-1, 1), 2).','.round($spread ? 25 - 19 * ($value - $low) / $spread : 18, 2))->implode(' ');
@endphp
<svg viewBox="0 0 84 32" class="sparkline" aria-hidden="true">
    <polygon points="0,32 {{ $points }} 83,32" fill="currentColor" opacity=".075"/>
    <polyline points="{{ $points }}" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
</svg>
