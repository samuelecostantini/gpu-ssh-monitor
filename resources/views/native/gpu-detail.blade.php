@php
    $gpuModel = $info->attributes['GPU Model'] ?? null;
    $vramPercent = $stats !== null && $stats->vramUsedMiB !== null && $stats->vramTotalMiB !== null && $stats->vramTotalMiB > 0
        ? (int) round($stats->vramUsedMiB / $stats->vramTotalMiB * 100)
        : null;
    $temperaturesText = $stats !== null
        ? collect($stats->temperatures)->map(fn ($value, $name) => $name.': '.$value.' °C')->implode(', ')
        : null;
@endphp

<native:top-bar :title="$gpuModel !== null ? $gpuModel : 'GPU #'.($gpuId)" subtitle="Live via lact cli" back />

<native:scroll-view class="w-full flex-1 bg-theme-background">
    <native:column class="w-full gap-5 p-4">

        {{-- Live stats --}}
        <native:column class="w-full gap-2 rounded-lg bg-theme-surface p-4">
            <native:row class="w-full items-center justify-between">
                <native:text class="text-lg font-bold text-theme-on-surface">Live stats</native:text>
                @if ($lastUpdated !== null)
                    <native:text class="text-xs text-theme-on-surface-variant">updated {{ $lastUpdated }}</native:text>
                @endif
            </native:row>

            @if ($stats === null)
                @if ($statsError !== null)
                    <native:text class="text-theme-destructive">{{ $statsError }}</native:text>
                @else
                    <native:row class="w-full items-center gap-2 py-2">
                        <native:activity-indicator />
                        <native:text class="text-theme-on-surface-variant">Waiting for first reading…</native:text>
                    </native:row>
                @endif
            @else
                @if ($stats->gpuClockMhz !== null)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">GPU Clock</native:text>
                        <native:text class="font-medium text-theme-on-surface">{{ $stats->gpuClockMhz }} MHz</native:text>
                    </native:row>
                @endif

                @if ($stats->vramClockMhz !== null)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">VRAM Clock</native:text>
                        <native:text class="font-medium text-theme-on-surface">{{ $stats->vramClockMhz }} MHz</native:text>
                    </native:row>
                @endif

                @if ($stats->gpuVoltageMv !== null)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">GPU Voltage</native:text>
                        <native:text class="font-medium text-theme-on-surface">{{ $stats->gpuVoltageMv }} mV</native:text>
                    </native:row>
                @endif

                @if ($stats->powerUsageW !== null)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">Power Usage</native:text>
                        <native:text class="font-medium text-theme-on-surface">
                            {{ rtrim(rtrim(number_format($stats->powerUsageW, 1), '0'), '.') }}{{ $stats->powerCapW !== null ? ' / '.rtrim(rtrim(number_format($stats->powerCapW, 0), '0'), '.').' W' : ' W' }}
                        </native:text>
                    </native:row>
                @endif

                @foreach ($stats->powerSensors as $sensorLabel => $sensorWatts)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">Power Sensor {{ $sensorLabel }}</native:text>
                        <native:text class="font-medium text-theme-on-surface">{{ $sensorWatts }} W</native:text>
                    </native:row>
                @endforeach

                @if ($temperaturesText !== null && $temperaturesText !== '')
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">Temperatures</native:text>
                        <native:text class="font-medium text-theme-on-surface">{{ $temperaturesText }}</native:text>
                    </native:row>
                @endif

                @if ($vramPercent !== null)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">VRAM Usage</native:text>
                        <native:text class="font-medium text-theme-on-surface">
                            {{ $stats->vramUsedMiB }} / {{ $stats->vramTotalMiB }} MiB ({{ $vramPercent }}%)
                        </native:text>
                    </native:row>
                @endif

                @if ($stats->throttling !== null)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">Throttling</native:text>
                        <native:text class="font-medium {{ $stats->isThrottled() ? 'text-theme-destructive' : 'text-theme-success' }}">
                            {{ $stats->throttling }}
                        </native:text>
                    </native:row>
                @endif

                @if ($stats->fanSpeedPercent !== null)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">Fan Speed</native:text>
                        <native:text class="font-medium text-theme-on-surface">
                            {{ rtrim(rtrim(number_format($stats->fanSpeedPercent, 0), '0'), '.') }}%{{ $stats->fanSpeedRpm !== null ? ' ('.$stats->fanSpeedRpm.' RPM)' : '' }}
                        </native:text>
                    </native:row>
                @endif

                @if ($stats->fanControlMode !== null)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">Fan Control Mode</native:text>
                        <native:text class="font-medium text-theme-on-surface">{{ $stats->fanControlMode }}</native:text>
                    </native:row>
                @endif
            @endif
        </native:column>

        {{-- Detailed info --}}
        <native:column class="w-full gap-2 rounded-lg bg-theme-surface p-4">
            <native:text class="text-lg font-bold text-theme-on-surface">Info</native:text>

            @if ($infoLoading)
                <native:row class="w-full items-center gap-2 py-2">
                    <native:activity-indicator />
                    <native:text class="text-theme-on-surface-variant">Loading GPU info…</native:text>
                </native:row>
            @elseif ($infoError !== null)
                <native:text class="text-theme-destructive">{{ $infoError }}</native:text>
                <native:button @press="retryInfo" variant="secondary" size="sm" icon="arrow.clockwise">Retry</native:button>
            @elseif ($info === null || $info->isEmpty())
                <native:text class="text-theme-on-surface-variant">No info available.</native:text>
            @else
                @foreach ($info->attributes as $key => $value)
                    <native:column class="w-full py-1">
                        <native:text class="text-xs text-theme-on-surface-variant">{{ $key }}</native:text>
                        <native:text class="text-theme-on-surface">{{ $value }}</native:text>
                    </native:column>
                @endforeach
            @endif
        </native:column>

    </native:column>
</native:scroll-view>