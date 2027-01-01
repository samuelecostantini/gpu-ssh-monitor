@php
    use App\Data\Format;

    $system = $snapshot?->system;
    $gpu = $snapshot?->primaryGpu();
    $gpuReading = $snapshot?->primaryStats();
@endphp
<native:scroll-view class="w-full flex-1">
    <native:column class="w-full gap-4 p-4">
        @include('native.dashboard.status-line')

        @if ($snapshot !== null)
            {{-- Inference --}}
            @if ($strata->isInstalled())
                <native:pressable class="w-full rounded-2xl bg-theme-surface" @navigate="'/hosts/'.$hostId.'/strata'" a11y-hint="Opens the Strata monitor">
                    <native:column class="w-full gap-4 p-4">
                        <native:row class="w-full items-center justify-between gap-2">
                            <native:text class="text-sm font-medium text-theme-on-surface-variant">Strata</native:text>
                            @include('native.partials.strata-state')
                        </native:row>

                        @if ($strata->isServing())
                            <native:text class="text-xl font-bold text-theme-on-surface">{{ $running?->name ?? $strata->model }}</native:text>

                            @include('native.partials.stats', ['stats' => [
                                ['value' => Format::number($strata->tokensPerSecond ?? $strata->lastTokensPerSecond ?? 0, 0), 'label' => $strata->tokensPerSecond !== null ? 'tok/s now' : 'tok/s last'],
                                ['value' => $strata->active.' / '.max(1, count($strata->slots)), 'label' => $strata->queued > 0 ? 'busy, '.$strata->queued.' waiting' : 'slots busy'],
                                ['value' => Format::count($strata->totalOutputTokens), 'label' => 'tokens out'],
                                ['value' => Format::duration($strata->uptimeSeconds), 'label' => 'serving'],
                            ]])

                            @if ($strata->context)
                                @include('native.partials.meter', [
                                    'label' => 'Context',
                                    'value' => Format::count($strata->contextUsed()).' / '.Format::count($strata->context),
                                    'ratio' => min(1.0, $strata->contextUsed() / $strata->context),
                                ])
                            @endif
                        @elseif ($strata->isUp())
                            <native:text class="text-xl font-bold text-theme-on-surface">{{ $running?->name ?? $strata->launch }}</native:text>
                            <native:progress-bar indeterminate />
                        @else
                            <native:text class="text-sm text-theme-on-surface-variant">No model is loaded. Pick a preset to start one.</native:text>
                            <native:button @press="setTab(1)" variant="primary" size="sm" ios-icon="play.fill" android-icon="play_arrow">Launch a model</native:button>
                        @endif
                    </native:column>
                </native:pressable>
            @endif

            {{-- The GPU that does the work --}}
            @if ($gpu !== null && $gpuReading !== null)
                <native:pressable class="w-full rounded-2xl bg-theme-surface" @navigate="'/hosts/'.$hostId.'/gpus/'.$gpu->index" a11y-hint="Opens the GPU details">
                    <native:column class="w-full gap-4 p-4">
                        <native:row class="w-full items-center justify-between gap-2">
                            <native:text class="flex-1 text-sm font-medium text-theme-on-surface-variant">{{ $gpu->name }}</native:text>
                            @if ($gpuReading->isThrottled())
                                <native:text class="text-xs font-semibold text-theme-destructive">Throttled</native:text>
                            @endif
                        </native:row>

                        <native:row class="w-full items-end gap-4">
                            <native:column class="gap-0">
                                <native:text class="text-5xl font-bold {{ Format::heatClass($gpuReading->hottest()) }}">{{ $gpuReading->hottest() !== null ? round($gpuReading->hottest()).'°' : '—' }}</native:text>
                                <native:text class="text-xs text-theme-on-surface-variant">hottest sensor</native:text>
                            </native:column>
                            <native:column class="flex-1">
                                @include('native.partials.sparkline', ['samples' => $gpuTempHistory, 'max' => 110, 'label' => 'GPU temperature trend'])
                            </native:column>
                        </native:row>

                        @include('native.partials.stats', ['stats' => array_map(
                            static fn (string $sensor, int|float $celsius): array => [
                                'value' => round($celsius).'°',
                                'label' => $sensor,
                                'class' => Format::heatClass($celsius),
                            ],
                            array_slice(array_keys($gpuReading->orderedTemperatures()), 0, 4),
                            array_slice(array_values($gpuReading->orderedTemperatures()), 0, 4),
                        )])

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
                        @if ($gpuReading->busyPercent !== null)
                            {{-- A busy GPU is the goal, not a warning: no heat colour. --}}
                            <native:column class="w-full gap-1.5">
                                <native:row class="w-full items-center justify-between gap-2">
                                    <native:text class="text-sm text-theme-on-surface-variant">Load</native:text>
                                    <native:text class="text-sm font-medium text-theme-on-surface">{{ $gpuReading->busyPercent }}%{{ $gpuReading->fanSpeedPercent !== null ? ' · fan '.round($gpuReading->fanSpeedPercent).'%' : '' }}</native:text>
                                </native:row>
                                <native:progress-bar :value="$gpuReading->busyPercent / 100" />
                            </native:column>
                        @endif
                    </native:column>
                </native:pressable>
            @else
                <native:column class="w-full gap-1 rounded-2xl bg-theme-surface p-4">
                    <native:text class="text-base font-semibold text-theme-on-surface">No GPU readings</native:text>
                    <native:text class="text-sm text-theme-on-surface-variant">{{ $snapshot->gpuError ?? 'Is lactd running on this host?' }}</native:text>
                </native:column>
            @endif

            {{-- CPU and memory --}}
            <native:column class="w-full gap-4 rounded-2xl bg-theme-surface p-4">
                <native:text class="text-sm font-medium text-theme-on-surface-variant">System</native:text>

                @include('native.partials.meter', [
                    'label' => 'CPU',
                    'value' => round($system->cpuUsagePercent ?? 0).'%'.($system->loadAvg !== null ? ' · load '.number_format($system->loadAvg[0], 2) : ''),
                    'ratio' => $system->cpuUsagePercent !== null ? $system->cpuUsagePercent / 100 : null,
                ])

                @if ($system->perCoreUsage !== [])
                    {{-- One bar per core, in core order. --}}
                    @php
                        $cores = $system->perCoreUsage;
                        ksort($cores);
                    @endphp
                    <native:row class="w-full items-end gap-1 h-[28]" a11y-label="Usage per core">
                        @foreach ($cores as $percent)
                            <native:column class="flex-1 h-[28] justify-end rounded-sm bg-theme-surface-variant">
                                <native:column class="w-full rounded-sm bg-theme-primary h-[{{ max(1, (int) round($percent / 100 * 28)) }}]" />
                            </native:column>
                        @endforeach
                    </native:row>
                @endif

                @include('native.partials.meter', [
                    'label' => 'Memory',
                    'value' => Format::bytes($system->memUsedBytes).' / '.Format::bytes($system->memTotalBytes),
                    'ratio' => $system->memoryRatio(),
                ])
                @if ($system->swapUsedBytes > 0)
                    @include('native.partials.meter', [
                        'label' => 'Swap',
                        'value' => Format::bytes($system->swapUsedBytes).' / '.Format::bytes($system->swapTotalBytes),
                        'ratio' => null,
                    ])
                @endif
            </native:column>

            {{-- Everything else with a thermometer --}}
            @if ($system->temps !== [])
                <native:column class="w-full gap-2 rounded-2xl bg-theme-surface p-4">
                    <native:text class="text-sm font-medium text-theme-on-surface-variant">Temperatures</native:text>
                    @foreach (array_chunk($system->temps, 2, true) as $pair)
                        <native:row class="w-full gap-6">
                            @foreach ($pair as $label => $celsius)
                                <native:row class="flex-1 items-center justify-between gap-2">
                                    <native:text class="flex-1 text-sm text-theme-on-surface-variant" max-lines="1">{{ $label }}</native:text>
                                    <native:text class="text-sm font-medium {{ Format::heatClass($celsius, 80, 92) }}">{{ round($celsius) }}°</native:text>
                                </native:row>
                            @endforeach
                            @if (count($pair) === 1)
                                <native:column class="flex-1" />
                            @endif
                        </native:row>
                    @endforeach
                </native:column>
            @endif

            {{-- Other GPUs, such as the one inside the CPU --}}
            @foreach ($snapshot->gpus as $other)
                @continue($other->index === $gpu?->index)
                @php $reading = $snapshot->gpuStats[$other->index] ?? null; @endphp
                <native:pressable class="w-full rounded-2xl bg-theme-surface" @navigate="'/hosts/'.$hostId.'/gpus/'.$other->index">
                    <native:row class="w-full items-center justify-between gap-3 p-4">
                        <native:column class="flex-1 gap-0.5">
                            <native:text class="text-sm font-medium text-theme-on-surface">{{ $other->name }}</native:text>
                            <native:text class="text-xs text-theme-on-surface-variant">{{ $other->gpuType ?? 'GPU' }} · {{ Format::vram($reading?->vramUsedMiB, $reading?->vramTotalMiB) }}</native:text>
                        </native:column>
                        <native:text class="text-base font-semibold text-theme-on-surface">{{ $reading?->hottest() !== null ? round($reading->hottest()).'°' : '—' }}</native:text>
                    </native:row>
                </native:pressable>
            @endforeach
        @endif
    </native:column>
</native:scroll-view>
