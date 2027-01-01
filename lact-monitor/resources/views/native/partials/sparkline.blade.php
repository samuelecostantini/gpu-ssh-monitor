{{-- Rolling bars, newest right. Needs $samples (list of ['t', 'v']), $max and
     $label for screen readers. Missing samples keep their place, so the
     chart fills from the right instead of stretching. --}}
@php
    $slots = 40;
    $height = 36;
    $bars = array_pad([], max(0, $slots - count($samples)), null);
    $bars = [...$bars, ...array_column(array_slice($samples, -$slots), 'v')];
@endphp
<native:row class="w-full items-end gap-0.5 h-[{{ $height }}]" a11y-label="{{ $label }}">
    @foreach ($bars as $value)
        <native:column class="flex-1 rounded-sm h-[{{ $value === null ? 2 : max(2, (int) round(min(1, $value / max(1, $max)) * $height)) }}] {{ $value === null ? 'bg-theme-surface-variant' : ($loop->last ? 'bg-theme-primary' : 'bg-theme-primary/45') }}" />
    @endforeach
</native:row>
