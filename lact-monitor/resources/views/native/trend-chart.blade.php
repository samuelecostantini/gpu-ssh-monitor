@php
    $legend = \App\NativeComponents\TrendChart::legendEntries($series, $unit);
    $hasPoints = $legend !== [];
    $chartHtml = $hasPoints ? \App\NativeComponents\TrendChart::document($series, $unit) : '';
    $unitText = $unit !== null ? ' ('.$unit.')' : '';
@endphp

<native:column class="w-full gap-2">
    <native:text class="text-sm font-semibold text-theme-on-surface-variant">{{ $label }}{{ $unitText }}</native:text>

    @if ($hasPoints)
        {{-- Fixed height: Chromium lays out a WRAP_CONTENT webview at zero height. --}}
        <native:webview class="w-full h-{{ $height }}" :html="$chartHtml" />

        {{-- Native legend: latest value per sensor, big enough to read. --}}
        <native:column class="w-full gap-1.5">
            @foreach ($legend as $entry)
                <native:row class="w-full items-center gap-2">
                    <native:circle :width="10" :height="10" :bg="$entry['color']" />
                    <native:text class="flex-1 text-sm text-theme-on-surface-variant">{{ $entry['name'] }}</native:text>
                    <native:text class="text-lg font-bold" :color="$entry['color']">{{ $entry['value'] }}</native:text>
                </native:row>
            @endforeach
        </native:column>
    @else
        <native:text class="text-xs text-theme-on-surface-variant">Collecting samples…</native:text>
    @endif
</native:column>