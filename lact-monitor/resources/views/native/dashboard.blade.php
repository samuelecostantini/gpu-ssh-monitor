@php
    // Byte counts as human-readable GiB/MiB.
    $gib = static function (?int $bytes): string {
        if ($bytes === null) {
            return '';
        }
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $value = (float) $bytes;
        $i = 0;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }
        $decimals = $i === 0 || $value >= 100 ? 0 : 1;
        $formatted = number_format($value, $decimals, '.', '');

        // Only trim trailing zeros when a decimal part exists — trimming
        // whole numbers would eat significant zeros ("100" → "1", "0" → "").
        if ($decimals > 0) {
            $formatted = rtrim(rtrim($formatted, '0'), '.');
        }

        return $formatted.' '.$units[$i];
    };

    // Semantic fill for meter bars: theme primary until things get warm.
    $meterColor = static function (?float $ratio): ?string {
        return match (true) {
            $ratio === null => null,
            $ratio >= 0.9 => '#EF4444',
            $ratio >= 0.7 => '#F59E0B',
            default => null,
        };
    };

    // Terminal lines for the modal, newest-first capped.
    $termLines = [];
    $statusText = '';
    $statusColor = 'text-zinc-400';

    if ($action !== null) {
        $termLines = $actionOutput === '' ? [] : explode("\n", rtrim($actionOutput, "\n"));

        if (count($termLines) > \App\NativeComponents\Dashboard::LINE_LIMIT) {
            $termLines = array_slice($termLines, -\App\NativeComponents\Dashboard::LINE_LIMIT);
        }

        $statusText = match ($actionStatus) {
            'finished' => $actionExitCode === 0
                ? 'Finished · exit 0'
                : 'Finished · exit '.$actionExitCode,
            'failed' => 'Could not start'.($actionError !== null ? ': '.$actionError : ''),
            'lost' => 'Connection lost — the link to the host dropped.',
            default => 'Running…',
        };

        $statusColor = match ($actionStatus) {
            'finished' => $actionExitCode === 0 ? 'text-green-400' : 'text-red-400',
            'failed' => 'text-red-400',
            'lost' => 'text-amber-400',
            default => 'text-zinc-400',
        };
    }
@endphp

@if ($noHost)
    <native:top-bar title="Home Lab Companion" subtitle="No lab host yet" />

    <native:column class="w-full flex-1 items-center justify-center gap-3 bg-theme-background p-6">
        <native:text class="text-xl font-bold text-theme-on-surface">No lab host yet</native:text>
        <native:text class="text-center text-theme-on-surface-variant">
            Add the SSH details of your home lab machine to start monitoring it and to run remote actions from your phone.
        </native:text>
        <native:button @navigate="'/hosts/new'" variant="primary" icon="plus">Add host</native:button>
    </native:column>
@else
    <native:column class="w-full h-full bg-theme-background">
        <native:top-bar title="Home Lab Companion" :subtitle="$hostEndpoint" />

        <native:pager horizontal :tabs="['Monitor', 'Actions']" :page="$tab" on-page-change="setTab" class="w-full flex-1">
            {{-- ─────────────────────────── Monitor ─────────────────────────── --}}
            <native:column native:key="page-monitor" class="w-full h-full">
                <native:scroll-view class="w-full flex-1">
                    <native:column class="w-full gap-4 p-4">

                        {{-- Status line --}}
                        <native:row class="w-full items-center justify-between gap-2">
                            <native:row class="items-center gap-2">
                                @if ($lastUpdated === null && $systemError === null)
                                    <native:activity-indicator />
                                    <native:text class="text-sm text-theme-on-surface-variant">Connecting to {{ $hostName }}…</native:text>
                                @elseif ($systemError !== null)
                                    <native:text class="flex-1 text-sm text-theme-destructive">{{ $systemError }}</native:text>
                                @else
                                    <native:circle :width="8" :height="8" bg="#22C55E" />
                                    <native:text class="text-xs text-theme-on-surface-variant">Live</native:text>
                                @endif
                            </native:row>
                            @if ($lastUpdated !== null)
                                <native:text class="text-xs text-theme-on-surface-variant">{{ $lastUpdated }}</native:text>
                            @endif
                        </native:row>

                        {{-- CPU --}}
                        <native:column class="w-full gap-3 rounded-lg bg-theme-surface p-4">
                            <native:row class="w-full items-center justify-between">
                                <native:text class="text-lg font-bold text-theme-on-surface">CPU</native:text>
                                @if ($system?->loadAvg !== null)
                                    <native:text class="text-sm text-theme-on-surface-variant">
                                        Load {{ number_format($system->loadAvg[0], 2) }} · {{ number_format($system->loadAvg[1], 2) }} · {{ number_format($system->loadAvg[2], 2) }}
                                    </native:text>
                                @endif
                            </native:row>

                            @if ($system?->cpuUsagePercent !== null)
                                @php $cpuRatio = $system->cpuUsagePercent / 100; @endphp
                                <native:column class="w-full gap-1">
                                    <native:row class="w-full items-center justify-between">
                                        <native:text class="text-theme-on-surface-variant">Usage</native:text>
                                        <native:text class="font-medium text-theme-on-surface">{{ round($system->cpuUsagePercent) }}%</native:text>
                                    </native:row>
                                    <native:progress-bar :value="$cpuRatio" :color="$meterColor($cpuRatio)" />
                                </native:column>
                            @endif

                            @php
                                $cores = $system?->perCoreUsage ?? [];
                                ksort($cores);
                                $cores = array_slice($cores, 0, 16, true);
                                $extraCores = count($system?->perCoreUsage ?? []) - count($cores);
                            @endphp
                            @if ($cores !== [])
                                <native:column class="w-full gap-1">
                                    @foreach ($cores as $core => $percent)
                                        <native:row class="w-full items-center gap-2">
                                            <native:text class="w-14 text-xs text-theme-on-surface-variant">Core {{ $core }}</native:text>
                                            <native:progress-bar class="flex-1" :value="$percent / 100" :color="$meterColor($percent / 100)" />
                                            <native:text class="w-10 text-right text-xs text-theme-on-surface-variant">{{ round($percent) }}%</native:text>
                                        </native:row>
                                    @endforeach
                                    @if ($extraCores > 0)
                                        <native:text class="text-xs text-theme-on-surface-variant">…and {{ $extraCores }} more cores</native:text>
                                    @endif
                                </native:column>
                            @endif
                        </native:column>

                        {{-- Memory --}}
                        <native:column class="w-full gap-3 rounded-lg bg-theme-surface p-4">
                            <native:row class="w-full items-center justify-between">
                                <native:text class="text-lg font-bold text-theme-on-surface">Memory</native:text>
                                @if ($system?->memTotalBytes !== null)
                                    <native:text class="text-sm text-theme-on-surface-variant">{{ $gib($system->memTotalBytes) }} total</native:text>
                                @endif
                            </native:row>

                            @if ($system?->memTotalBytes !== null && $system?->memUsedBytes !== null)
                                @php $memRatio = $system->memoryRatio(); @endphp
                                <native:column class="w-full gap-1">
                                    <native:row class="w-full items-center justify-between">
                                        <native:text class="text-theme-on-surface-variant">In use</native:text>
                                        <native:text class="font-medium text-theme-on-surface">
                                            {{ $gib($system->memUsedBytes) }} / {{ $gib($system->memTotalBytes) }}@if ($system->memAvailableBytes !== null) ({{ $gib($system->memAvailableBytes) }} free)@endif
                                        </native:text>
                                    </native:row>
                                    <native:progress-bar :value="$memRatio" :color="$meterColor($memRatio)" />
                                </native:column>
                            @endif

                            @if ($system?->swapTotalBytes !== null && $system->swapTotalBytes > 0)
                                <native:row class="w-full items-center justify-between py-1">
                                    <native:text class="text-theme-on-surface-variant">Swap</native:text>
                                    <native:text class="font-medium text-theme-on-surface">
                                        {{ $gib($system->swapUsedBytes ?? 0) }} / {{ $gib($system->swapTotalBytes) }}
                                    </native:text>
                                </native:row>
                            @endif
                        </native:column>

                        {{-- Temperatures --}}
                        <native:column class="w-full gap-2 rounded-lg bg-theme-surface p-4">
                            <native:text class="text-lg font-bold text-theme-on-surface">Temperatures</native:text>
                            @if ($system !== null && $system->temps !== [])
                                @foreach ($system->temps as $label => $celsius)
                                    <native:row class="w-full items-center justify-between py-0.5">
                                        <native:text class="flex-1 text-theme-on-surface-variant">{{ $label }}</native:text>
                                        <native:text class="font-medium text-theme-on-surface">{{ round($celsius, 1) }}°C</native:text>
                                    </native:row>
                                @endforeach
                            @else
                                <native:text class="text-sm text-theme-on-surface-variant">No temperature sensors reported.</native:text>
                            @endif
                        </native:column>

                        {{-- GPUs --}}
                        <native:column class="w-full gap-3">
                            <native:text class="text-lg font-bold text-theme-on-surface">GPUs</native:text>

                            @if ($gpus === [])
                                <native:text class="text-sm text-theme-on-surface-variant">
                                    {{ $systemError !== null ? 'GPU list unavailable.' : 'No GPUs found — is lactd running on this host?' }}
                                </native:text>
                            @endif

                            @foreach ($gpus as $gpu)
                                @php
                                    $gs = $gpuStats[$gpu->index] ?? null;
                                    $vramRatio = null;
                                    if ($gs?->vramUsedMiB !== null && $gs?->vramTotalMiB !== null && $gs->vramTotalMiB > 0) {
                                        $vramRatio = min(1.0, $gs->vramUsedMiB / $gs->vramTotalMiB);
                                    }
                                    $bits = [];
                                    if ($gs !== null) {
                                        if ($gs->temperatures !== []) {
                                            $bits[] = round(max($gs->temperatures)).'°C';
                                        }
                                        if ($gs->powerUsageW !== null) {
                                            $bits[] = number_format($gs->powerUsageW, 0, '.', '').'W';
                                        }
                                        if ($gs->fanSpeedPercent !== null) {
                                            $bits[] = round($gs->fanSpeedPercent).'% fan';
                                        }
                                    }
                                @endphp
                                <native:pressable class="w-full rounded-lg bg-theme-surface" @navigate="'/hosts/' . $hostId . '/gpus/' . $gpu->index">
                                    <native:column class="w-full gap-2 p-4">
                                        <native:row class="w-full items-center justify-between">
                                            <native:text class="flex-1 text-base font-semibold text-theme-on-surface">{{ $gpu->name }}</native:text>
                                            @if ($gs?->isThrottled())
                                                <native:text class="text-xs font-medium text-theme-destructive">Throttled</native:text>
                                            @endif
                                        </native:row>

                                        @if ($gs !== null)
                                            @if ($vramRatio !== null)
                                                <native:column class="w-full gap-1">
                                                    <native:row class="w-full items-center justify-between">
                                                        <native:text class="text-sm text-theme-on-surface-variant">VRAM</native:text>
                                                        <native:text class="text-sm font-medium text-theme-on-surface">{{ $gs->vramUsedMiB }} / {{ $gs->vramTotalMiB }} MiB</native:text>
                                                    </native:row>
                                                    <native:progress-bar :value="$vramRatio" :color="$meterColor($vramRatio)" />
                                                </native:column>
                                            @endif

                                            @if ($bits !== [])
                                                <native:text class="text-sm text-theme-on-surface-variant">{{ implode(' · ', $bits) }}</native:text>
                                            @else
                                                <native:text class="text-sm text-theme-on-surface-variant">No stats yet…</native:text>
                                            @endif

                                            <native:text class="text-xs text-theme-on-surface-variant">{{ $gpu->pciId }}</native:text>
                                        @else
                                            <native:text class="text-sm text-theme-on-surface-variant">Waiting for first reading…</native:text>
                                        @endif
                                    </native:column>
                                </native:pressable>
                            @endforeach
                        </native:column>

                        {{-- Strata placeholder --}}
                        <native:column class="w-full gap-1 rounded-lg bg-theme-surface p-4">
                            <native:text class="text-lg font-bold text-theme-on-surface-variant">Strata</native:text>
                            <native:text class="text-sm text-theme-on-surface-variant">
                                Not connected yet — the Strata monitor arrives with step 2.
                            </native:text>
                        </native:column>
                    </native:column>
                </native:scroll-view>
            </native:column>

            {{-- ─────────────────────────── Actions ─────────────────────────── --}}
            <native:column native:key="page-actions" class="w-full h-full">
                <native:scroll-view class="w-full flex-1">
                    <native:column class="w-full gap-3 p-4">
                        <native:text class="text-lg font-bold text-theme-on-surface">Remote actions</native:text>
                        <native:text class="text-sm text-theme-on-surface-variant">
                            Commands run on {{ $hostName }} — tap one to watch its output live.
                        </native:text>

                        {{-- Two-column tile grid: actions chunked into rows of
                             two, each tile stretched to its row's height. --}}
                        @php
                            $actionRows = array_chunk(\App\Data\LabActions::all(), 2);
                        @endphp
                        @foreach ($actionRows as $actionRow)
                            <native:row class="w-full items-stretch gap-3">
                                @foreach ($actionRow as $item)
                                    <native:pressable class="flex-1 rounded-lg bg-theme-surface" @press="openAction('{{ $item['key'] }}')">
                                        <native:column class="w-full items-start gap-2 p-4">
                                            <native:icon :ios="$item['ios']" :android="$item['android']" :size="28" :class="$item['destructive'] ? 'text-theme-destructive' : 'text-theme-primary'" />
                                            <native:text class="text-sm font-semibold leading-snug {{ $item['destructive'] ? 'text-theme-destructive' : 'text-theme-on-surface' }}">{{ $item['label'] }}</native:text>
                                            <native:text class="text-xs text-theme-on-surface-variant">{{ $item['description'] }}</native:text>
                                        </native:column>
                                    </native:pressable>
                                @endforeach
                                @if (count($actionRow) === 1)
                                    <native:spacer />
                                @endif
                            </native:row>
                        @endforeach

                        <native:text class="text-xs text-theme-on-surface-variant">
                            Powering off needs passwordless sudo for the SSH user (NOPASSWD in sudoers).
                        </native:text>

                        {{-- Custom commands --}}
                        <native:column class="w-full gap-3">
                            <native:row class="w-full items-center justify-between">
                                <native:text class="text-lg font-bold text-theme-on-surface">Custom commands</native:text>
                                <native:button @press="startAddCommand" variant="secondary" size="sm" icon="plus">Add</native:button>
                            </native:row>

                            @forelse ($customCommands as $custom)
                                <native:row class="w-full items-center gap-2">
                                    <native:pressable class="flex-1 rounded-lg bg-theme-surface" @press="openCustomCommand({{ $custom->id }})">
                                        <native:row class="w-full items-center gap-3 p-4">
                                            <native:icon :ios="'terminal'" :android="'terminal'" :size="24" class="text-theme-primary" />
                                            <native:column class="flex-1 gap-0.5">
                                                <native:text class="text-base font-semibold text-theme-on-surface">{{ $custom->name }}</native:text>
                                                <native:text class="text-xs text-theme-on-surface-variant">{{ \Illuminate\Support\Str::limit($custom->command, 80) }}</native:text>
                                            </native:column>
                                            <native:icon :ios="'chevron.right'" :android="'chevron_right'" :size="14" class="text-theme-on-surface-variant" />
                                        </native:row>
                                    </native:pressable>
                                    <native:button @press="deleteCustomCommand({{ $custom->id }})" variant="secondary" size="sm" :ios="'trash'" :android="'delete'" />
                                </native:row>
                            @empty
                                <native:text class="text-sm text-theme-on-surface-variant">
                                    No custom commands yet — add one to run it on {{ $hostName }} in a detached tmux session.
                                </native:text>
                            @endforelse
                        </native:column>

                        {{-- Host settings --}}
                        <native:column class="w-full gap-3 rounded-lg bg-theme-surface p-4">
                            <native:text class="text-sm font-semibold text-theme-on-surface-variant">Host</native:text>
                            <native:row class="w-full items-center justify-between gap-3">
                                <native:column class="flex-1 gap-0.5">
                                    <native:text class="text-base font-medium text-theme-on-surface">{{ $hostName }}</native:text>
                                    <native:text class="text-xs text-theme-on-surface-variant">{{ $hostEndpoint }}</native:text>
                                </native:column>
                                <native:button @navigate="'/hosts/' . $hostId" variant="secondary" size="sm" icon="pencil">Edit</native:button>
                            </native:row>
                            <native:button class="w-full" @press="forgetHost" variant="destructive">Forget host</native:button>
                        </native:column>
                    </native:column>
                </native:scroll-view>
            </native:column>
        </native:pager>
    </native:column>

    {{-- ───────────────────────── Terminal modal ───────────────────────── --}}
    <native:modal :visible="$action !== null" transition="fade" @dismiss="closeAction">
        <native:column class="w-full h-full bg-zinc-950">
            <native:row class="w-full items-center justify-between gap-3 bg-zinc-900 p-4">
                <native:column class="flex-1 gap-1">
                    <native:text class="text-base font-bold text-zinc-100">{{ $action['label'] ?? '' }}</native:text>
                    @if ($actionStatus === 'running')
                        <native:row class="items-center gap-2">
                            <native:activity-indicator />
                            <native:text class="text-xs text-zinc-400">Running…</native:text>
                        </native:row>
                    @else
                        <native:text class="text-xs {{ $statusColor }}">{{ $statusText }}</native:text>
                    @endif
                </native:column>
                <native:button @press="closeAction" variant="secondary" size="sm">Close</native:button>
            </native:row>

            {{-- Lines are direct children of the scroll-view so auto-scroll
                 can address the newest one by index. --}}
            <native:scroll-view class="w-full flex-1 p-4" :auto-scroll-to="max(0, count($termLines) - 1)" :auto-scroll-token="$actionUpdate" auto-scroll-animated>
                @if ($termLines === [] && $actionStatus === 'running')
                    <native:text class="font-mono text-xs text-zinc-500">Waiting for output…</native:text>
                @endif
                @foreach ($termLines as $line)
                    <native:text class="font-mono text-xs text-zinc-100">{{ $line }}</native:text>
                @endforeach
            </native:scroll-view>
        </native:column>
    </native:modal>

    {{-- ─────────────────── Add custom command modal ─────────────────── --}}
    <native:modal :visible="$addingCommand" transition="fade" @dismiss="cancelAddCommand">
        <native:column class="w-full h-full bg-theme-background">
            <native:row class="w-full items-center justify-between gap-3 bg-theme-surface p-4">
                <native:text class="flex-1 text-base font-bold text-theme-on-surface">New custom command</native:text>
                <native:button @press="cancelAddCommand" variant="secondary" size="sm">Close</native:button>
            </native:row>

            <native:scroll-view class="w-full flex-1">
                <native:column class="w-full gap-4 p-4">
                    <native:text class="text-sm text-theme-on-surface-variant">
                        Runs once on {{ $hostName }} in a detached tmux session — its output streams
                        in the terminal, and closing the terminal never stops it.
                    </native:text>

                    <native:outlined-text-input class="w-full" label="Name" placeholder="Backup the config"
                        native:model="commandName" />

                    <native:outlined-text-input class="w-full" label="Command" placeholder="tar -czf /tmp/config.tgz /etc"
                        multiline native:model="commandText" />

                    @if ($commandError !== null)
                        <native:text class="text-theme-destructive">{{ $commandError }}</native:text>
                    @endif

                    <native:button class="w-full" @press="saveCustomCommand" variant="primary" icon="plus">
                        Add command
                    </native:button>
                </native:column>
            </native:scroll-view>
        </native:column>
    </native:modal>
@endif