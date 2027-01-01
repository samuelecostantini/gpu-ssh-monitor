@php
    use App\Data\Format;

    $strata = $snapshot?->strata;
    $gpuReading = $snapshot?->primaryStats();

    // Colour follows the sensor; validated for colour blindness on both themes.
    $sensorColors = ['junction' => '#EB6834', 'mem' => '#2A78D6', 'edge' => '#1BAF7A'];
    $fallbackColors = array_values($sensorColors);
    $tempSeries = [];

    foreach (array_keys($tempHistory) as $position => $sensor) {
        $tempSeries[] = [
            'name' => ucfirst($sensor),
            'color' => $sensorColors[$sensor] ?? $fallbackColors[$position % 3],
            'points' => $tempHistory[$sensor],
        ];
    }
@endphp

<native:top-bar title="Strata" :subtitle="$strata?->model ?? 'Inference server'" back />

<native:scroll-view class="w-full flex-1 bg-theme-background">
    <native:column class="w-full gap-4 p-4">
        @if ($fetchError !== null)
            <native:text class="text-sm text-theme-destructive">{{ $fetchError }}</native:text>
        @endif

        @if ($strata === null)
            @if ($fetchError === null)
                <native:row class="w-full items-center gap-2">
                    <native:activity-indicator />
                    <native:text class="text-sm text-theme-on-surface-variant">Waiting for the first reading…</native:text>
                </native:row>
            @endif
        @else
            <native:column class="w-full gap-4 rounded-2xl bg-theme-surface p-4">
                <native:row class="w-full items-center justify-between gap-2">
                    @include('native.partials.strata-state')
                    <native:text class="text-xs text-theme-on-surface-variant">{{ $lastUpdated }}</native:text>
                </native:row>

                @if ($strata->isServing())
                    <native:row class="w-full items-end gap-4">
                        <native:column class="gap-0">
                            <native:text class="text-5xl font-bold text-theme-on-surface">{{ Format::number($strata->tokensPerSecond ?? $strata->lastTokensPerSecond ?? 0, 0) }}</native:text>
                            <native:text class="text-xs text-theme-on-surface-variant">{{ $strata->tokensPerSecond !== null ? 'tokens per second' : 'tok/s, last answer' }}</native:text>
                        </native:column>
                        <native:column class="flex-1">
                            @include('native.partials.sparkline', [
                                'samples' => $speedHistory,
                                'max' => max([10, ...array_column($speedHistory, 'v')]),
                                'label' => 'Answer speed trend',
                            ])
                        </native:column>
                    </native:row>

                    @include('native.partials.stats', ['stats' => [
                        ['value' => Format::count($strata->totalRequests), 'label' => 'requests'],
                        ['value' => Format::count($strata->totalPromptTokens), 'label' => 'tokens in'],
                        ['value' => Format::count($strata->totalOutputTokens), 'label' => 'tokens out'],
                        ['value' => Format::duration($strata->uptimeSeconds), 'label' => 'serving'],
                    ]])
                @else
                    <native:text class="text-sm text-theme-on-surface-variant">
                        {{ $strata->isUp() ? 'The model is being loaded. Readings start when it is ready.' : 'No model is loaded. Launch one from the Actions tab.' }}
                    </native:text>
                @endif
            </native:column>

            @if ($gpuReading !== null)
                <native:column class="w-full gap-4 rounded-2xl bg-theme-surface p-4">
                    @if ($tempSeries !== [])
                        <native:trend-chart label="GPU temperature" unit="°C" :series="$tempSeries" />
                    @endif
                    @include('native.partials.meter', [
                        'label' => 'VRAM',
                        'value' => Format::vram($gpuReading->vramUsedMiB, $gpuReading->vramTotalMiB),
                        'ratio' => $gpuReading->vramRatio(),
                    ])
                    @if ($gpuReading->powerUsageW !== null)
                        @include('native.partials.meter', [
                            'label' => 'Power',
                            'value' => round($gpuReading->powerUsageW).($gpuReading->powerCapW !== null ? ' / '.round($gpuReading->powerCapW) : '').' W',
                            'ratio' => $gpuReading->powerRatio(),
                        ])
                    @endif
                </native:column>
            @endif

            @if ($strata->slots !== [])
                <native:column class="w-full gap-4 rounded-2xl bg-theme-surface p-4">
                    <native:text class="text-base font-bold text-theme-on-surface">Slots</native:text>
                    @foreach ($strata->slots as $index => $slot)
                        @include('native.partials.meter', [
                            'label' => 'Slot '.($index + 1).' · '.$slot['state'].($slot['tokensPerSecond'] ? ' at '.Format::number($slot['tokensPerSecond'], 0).' tok/s' : ''),
                            'value' => Format::count($slot['heldTokens']).' tokens',
                            'ratio' => $strata->context ? min(1.0, $slot['heldTokens'] / $strata->context) : null,
                        ])
                    @endforeach
                </native:column>
            @endif

            @if ($strata->recent !== [])
                <native:column class="w-full gap-3 rounded-2xl bg-theme-surface p-4">
                    <native:text class="text-base font-bold text-theme-on-surface">Recent requests</native:text>
                    @foreach ($strata->recent as $request)
                        <native:row class="w-full items-center justify-between gap-3">
                            <native:column class="flex-1 gap-0.5">
                                <native:text class="text-sm text-theme-on-surface">{{ Format::count($request['promptTokens']) }} in, {{ Format::count($request['outputTokens']) }} out</native:text>
                                <native:text class="text-xs text-theme-on-surface-variant">{{ Format::duration(max(0, time() - $request['time'])) }} ago · took {{ Format::number($request['duration']) }}s{{ in_array($request['finish'], ['stop', ''], true) ? '' : ' · '.$request['finish'] }}</native:text>
                            </native:column>
                            <native:text class="text-sm font-semibold text-theme-on-surface">{{ $request['tokensPerSecond'] !== null ? Format::number($request['tokensPerSecond'], 0).' tok/s' : '—' }}</native:text>
                        </native:row>
                    @endforeach
                </native:column>
            @endif
        @endif
    </native:column>
</native:scroll-view>
