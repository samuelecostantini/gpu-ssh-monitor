{{-- One labelled bar: $label, $value (text), $ratio (0..1 or null). --}}
<native:column class="w-full gap-1.5">
    <native:row class="w-full items-center justify-between gap-2">
        <native:text class="text-sm text-theme-on-surface-variant">{{ $label }}</native:text>
        <native:text class="text-sm font-medium text-theme-on-surface">{{ $value }}</native:text>
    </native:row>
    @if ($ratio !== null)
        <native:progress-bar :value="$ratio" :color="\App\Data\Format::meterColor($ratio)" />
    @endif
</native:column>
