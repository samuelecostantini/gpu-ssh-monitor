{{-- A row of figures: $stats is a list of ['value', 'label', 'class'?]. --}}
<native:row class="w-full gap-3">
    @foreach ($stats as $stat)
        <native:column class="flex-1 gap-0.5">
            <native:text class="text-lg font-bold {{ $stat['class'] ?? 'text-theme-on-surface' }}" max-lines="1" min-scale="0.6">{{ $stat['value'] }}</native:text>
            <native:text class="text-xs text-theme-on-surface-variant" max-lines="1">{{ $stat['label'] }}</native:text>
        </native:column>
    @endforeach
</native:row>
