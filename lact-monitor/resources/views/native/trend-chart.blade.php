@php
    $hasPoints = false;

    foreach ($series as $entry) {
        if (($entry['points'] ?? []) !== []) {
            $hasPoints = true;
            break;
        }
    }

    $chartHtml = $hasPoints ? \App\NativeComponents\TrendChart::document($series, $unit) : '';
    $unitText = $unit !== null ? ' ('.$unit.')' : '';
@endphp

<native:column class="w-full gap-1">
    <native:text class="text-xs text-theme-on-surface-variant">{{ $label }}{{ $unitText }}</native:text>

    @if ($hasPoints)
        {{-- Fixed height: Chromium lays out a WRAP_CONTENT webview at zero height. --}}
        <native:webview class="w-full h-{{ $height }}" :html="$chartHtml" />
    @else
        <native:text class="text-xs text-theme-on-surface-variant">Collecting samples…</native:text>
    @endif
</native:column>