@php
    $gpuModel = $info->attributes['GPU Model'] ?? null;
    $temperatures = $stats?->temperatures ?? [];
    $throttled = $stats !== null && $stats->isThrottled();
    $maxTemp = $temperatures !== [] ? max($temperatures) : null;

    $vramPercent = null;
    $vramRatio = null;
    if ($stats?->vramUsedMiB !== null && $stats->vramTotalMiB !== null && $stats->vramTotalMiB > 0) {
        $vramRatio = min(1.0, $stats->vramUsedMiB / $stats->vramTotalMiB);
        $vramPercent = (int) round($vramRatio * 100);
    }

    $powerRatio = null;
    if ($stats?->powerUsageW !== null && $stats->powerCapW !== null && $stats->powerCapW > 0) {
        $powerRatio = min(1.0, $stats->powerUsageW / $stats->powerCapW);
    }

    $fanRatio = $stats?->fanSpeedPercent !== null
        ? min(1.0, max(0.0, $stats->fanSpeedPercent / 100))
        : null;

    $meterColor = \App\Data\Format::meterColor(...);

    $watts = static fn (?float $w): string => $w === null ? '' : rtrim(rtrim(number_format($w, 1), '0'), '.');

    $tiles = [];
    if ($maxTemp !== null) {
        $tiles[] = ['value' => $maxTemp.'°', 'label' => 'Max temp'];
    }
    if ($stats?->powerUsageW !== null) {
        $tiles[] = ['value' => $watts($stats->powerUsageW).'W', 'label' => 'Power'];
    }
    if ($stats?->gpuClockMhz !== null) {
        $tiles[] = ['value' => number_format($stats->gpuClockMhz), 'label' => 'Clock MHz'];
    }
    if ($stats?->fanSpeedPercent !== null) {
        $tiles[] = ['value' => round($stats->fanSpeedPercent).'%', 'label' => 'Fan'];
    }

    // At most three sensors; validated for colour blindness on both themes.
    $sensorPalette = ['#EB6834', '#2A78D6', '#1BAF7A'];

    $tempSeries = [];
    $paletteIndex = 0;

    foreach ($tempHistory as $sensor => $points) {
        $tempSeries[] = [
            'name' => ucfirst($sensor),
            'color' => $sensorPalette[$paletteIndex % count($sensorPalette)],
            'points' => $points,
        ];
        $paletteIndex++;
    }

    $powerSeries = $powerHistory === []
        ? []
        : [['name' => 'Power', 'color' => '#2A78D6', 'points' => $powerHistory]];
@endphp

<native:top-bar :title="$gpuModel !== null ? $gpuModel : 'GPU #'.($gpuId)" subtitle="Live via lact cli" back />

<native:scroll-view class="w-full flex-1 bg-theme-background">
    <native:column class="w-full gap-5 p-4">

        {{-- Status line --}}
        <native:column class="w-full gap-3 rounded-2xl bg-theme-surface p-4">
            <native:row class="w-full items-center justify-between">
                <native:row class="items-center gap-2">
                    @if ($stats === null)
                        <native:circle :width="10" :height="10" bg="#9CA3AF" />
                        <native:text class="font-semibold text-theme-on-surface-variant">
                            {{ $statsError !== null ? 'No data' : 'Connecting…' }}
                        </native:text>
                    @else
                        <native:circle :width="10" :height="10" :bg="$throttled ? '#EF4444' : '#22C55E'" />
                        <native:text class="font-semibold {{ $throttled ? 'text-theme-destructive' : 'text-theme-success' }}">
                            {{ $throttled ? 'Throttled: '.$stats->throttling : 'Healthy' }}
                        </native:text>
                    @endif
                </native:row>
                @if ($lastUpdated !== null)
                    <native:text class="text-xs text-theme-on-surface-variant">{{ $lastUpdated }}</native:text>
                @endif
            </native:row>

            {{-- Headline tiles --}}
            @if ($tiles !== [])
                <native:row class="w-full justify-between gap-2">
                    @foreach ($tiles as $tile)
                        <native:column class="flex-1 items-center gap-0">
                            <native:text class="text-lg font-bold text-theme-on-surface">{{ $tile['value'] }}</native:text>
                            <native:text class="text-xs text-theme-on-surface-variant">{{ $tile['label'] }}</native:text>
                        </native:column>
                    @endforeach
                </native:row>
            @endif
        </native:column>

        {{-- Trend charts --}}
        @if ($tempSeries !== [] || $powerSeries !== [])
            <native:column class="w-full gap-4 rounded-2xl bg-theme-surface p-4">
                <native:text class="text-lg font-bold text-theme-on-surface">Trend</native:text>

                @if ($tempSeries !== [])
                    <native:trend-chart label="Temperature" unit="°C" :series="$tempSeries" />
                @endif

                @if ($powerSeries !== [])
                    <native:trend-chart label="Power" unit="W" height="32" :series="$powerSeries" />
                @endif
            </native:column>
        @endif

        {{-- Live stats --}}
        <native:column class="w-full gap-3 rounded-2xl bg-theme-surface p-4">
            <native:row class="w-full items-center justify-between">
                <native:text class="text-lg font-bold text-theme-on-surface">Live stats</native:text>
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
                {{-- VRAM meter --}}
                @if ($vramRatio !== null)
                    <native:column class="w-full gap-1">
                        <native:row class="w-full items-center justify-between">
                            <native:text class="text-theme-on-surface-variant">VRAM</native:text>
                            <native:text class="font-medium text-theme-on-surface">
                                {{ $stats->vramUsedMiB }} / {{ $stats->vramTotalMiB }} MiB ({{ $vramPercent }}%)
                            </native:text>
                        </native:row>
                        <native:progress-bar :value="$vramRatio" :color="$meterColor($vramRatio)" />
                    </native:column>
                @endif

                {{-- Power meter --}}
                @if ($powerRatio !== null)
                    <native:column class="w-full gap-1">
                        <native:row class="w-full items-center justify-between">
                            <native:text class="text-theme-on-surface-variant">Power</native:text>
                            <native:text class="font-medium text-theme-on-surface">
                                {{ $watts($stats->powerUsageW) }} / {{ $watts($stats->powerCapW) }} W
                            </native:text>
                        </native:row>
                        <native:progress-bar :value="$powerRatio" :color="$meterColor($powerRatio)" />
                    </native:column>
                @endif

                {{-- Fan meter --}}
                @if ($fanRatio !== null)
                    <native:column class="w-full gap-1">
                        <native:row class="w-full items-center justify-between">
                            <native:text class="text-theme-on-surface-variant">Fan</native:text>
                            <native:text class="font-medium text-theme-on-surface">
                                {{ round($stats->fanSpeedPercent) }}%{{ $stats->fanSpeedRpm !== null ? ' ('.$stats->fanSpeedRpm.' RPM)' : '' }}
                            </native:text>
                        </native:row>
                        <native:progress-bar :value="$fanRatio" :color="$meterColor($fanRatio)" />
                    </native:column>
                @endif

                @foreach ($stats->orderedTemperatures() as $sensor => $celsius)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">{{ ucfirst($sensor) }} temperature</native:text>
                        <native:text class="font-medium {{ \App\Data\Format::heatClass($celsius) }}">{{ $celsius }}°C</native:text>
                    </native:row>
                @endforeach

                @if ($stats->busyPercent !== null)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">Load</native:text>
                        <native:text class="font-medium text-theme-on-surface">{{ $stats->busyPercent }}%</native:text>
                    </native:row>
                @endif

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

                @foreach ($stats->powerSensors as $sensorLabel => $sensorWatts)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">Power Sensor {{ $sensorLabel }}</native:text>
                        <native:text class="font-medium text-theme-on-surface">{{ $sensorWatts }} W</native:text>
                    </native:row>
                @endforeach

                @if ($stats->fanControlMode !== null)
                    <native:row class="w-full items-center justify-between py-1">
                        <native:text class="text-theme-on-surface-variant">Fan Control Mode</native:text>
                        <native:text class="font-medium text-theme-on-surface">{{ $stats->fanControlMode }}</native:text>
                    </native:row>
                @endif
            @endif
        </native:column>

        {{-- Detailed info --}}
        <native:column class="w-full gap-2 rounded-2xl bg-theme-surface p-4">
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