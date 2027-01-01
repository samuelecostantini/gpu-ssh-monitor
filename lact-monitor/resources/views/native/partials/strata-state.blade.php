{{-- Strata's state as a dot and a word. Needs $strata. --}}
@php
    $tone = match (true) {
        in_array($strata->state, ['reading', 'generating'], true) => ['bg-theme-primary/15', 'bg-theme-primary', 'text-theme-primary'],
        $strata->isServing() => ['bg-theme-success/15', 'bg-theme-success', 'text-theme-success'],
        $strata->isUp() => ['bg-theme-warning/15', 'bg-theme-warning', 'text-theme-warning'],
        $strata->state === 'failed' => ['bg-theme-destructive/15', 'bg-theme-destructive', 'text-theme-destructive'],
        default => ['bg-theme-surface-variant', 'bg-theme-on-surface-variant', 'text-theme-on-surface-variant'],
    };
@endphp
<native:row class="items-center gap-1.5 rounded-full px-2.5 py-1 {{ $tone[0] }}">
    <native:column class="w-[7] h-[7] rounded-full {{ $tone[1] }}" />
    <native:text class="text-xs font-semibold {{ $tone[2] }}">{{ $strata->label() }}</native:text>
</native:row>
