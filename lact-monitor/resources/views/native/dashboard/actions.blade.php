<native:scroll-view class="w-full flex-1">
    <native:column class="w-full gap-4 p-4">
        @include('native.dashboard.status-line')

        {{-- Strata: pick a preset, launch it --}}
        <native:column class="w-full gap-3 rounded-2xl bg-theme-surface p-4">
            <native:row class="w-full items-center justify-between gap-2">
                <native:text class="text-lg font-bold text-theme-on-surface">Strata</native:text>
                @if ($snapshot !== null)
                    @include('native.partials.strata-state')
                @endif
            </native:row>

            @if ($snapshot === null)
                <native:text class="text-sm text-theme-on-surface-variant">Presets appear once the PC answers.</native:text>
            @elseif (! $strata->isInstalled())
                <native:text class="text-sm text-theme-on-surface-variant">The strata command was not found on this host.</native:text>
            @elseif ($snapshot->presets === [])
                <native:text class="text-sm text-theme-on-surface-variant">No saved presets. Save one on the PC with: strata launch --save-preset "My preset"</native:text>
            @else
                <native:column class="w-full gap-2">
                    @foreach ($snapshot->presets as $index => $preset)
                        @php
                            $isSelected = $preset->name === $selected?->name;
                            $isRunning = $preset->name === $running?->name;
                        @endphp
                        <native:pressable native:key="preset-{{ $index }}" @press="selectPreset({{ $index }})"
                            class="w-full rounded-xl border {{ $isSelected ? 'border-theme-primary bg-theme-primary/15' : 'border-theme-outline-variant' }}"
                            a11y-label="{{ $preset->name }}{{ $isSelected ? ', selected' : '' }}{{ $isRunning ? ', running' : '' }}">
                            <native:row class="w-full items-center gap-3 p-3">
                                <native:icon :ios="$isSelected ? 'largecircle.fill.circle' : 'circle'" :android="$isSelected ? 'radio_button_checked' : 'radio_button_unchecked'" :size="20" class="{{ $isSelected ? 'text-theme-primary' : 'text-theme-on-surface-variant' }}" />
                                <native:column class="flex-1 gap-0.5">
                                    <native:text class="text-base font-semibold text-theme-on-surface">{{ $preset->name }}</native:text>
                                    <native:text class="text-xs text-theme-on-surface-variant">{{ $preset->summary() }}</native:text>
                                </native:column>
                                @if ($isRunning)
                                    <native:text class="text-xs font-semibold text-theme-success">{{ $strata->isServing() ? 'Running' : 'Loading' }}</native:text>
                                @endif
                            </native:row>
                        </native:pressable>
                    @endforeach
                </native:column>

                @php $alreadyUp = $selected !== null && $selected->name === $running?->name; @endphp
                <native:row class="w-full gap-3">
                    <native:button class="flex-1" @press="launchStrata" variant="primary" ios-icon="play.fill" android-icon="play_arrow"
                        :disabled="$selected === null || $alreadyUp || $fetchError !== null">{{ $alreadyUp ? 'Running' : ($strata->isUp() ? 'Switch model' : 'Launch') }}</native:button>
                    @if ($strata->isUp())
                        <native:button @press="confirm('stop')" variant="secondary" ios-icon="stop.fill" android-icon="stop">Stop</native:button>
                    @endif
                </native:row>
            @endif
        </native:column>

        {{-- Services --}}
        <native:column class="w-full rounded-2xl bg-theme-surface px-4 py-2">
            <native:row class="w-full items-center gap-3 py-3">
                <native:icon ios="terminal" android="terminal" :size="24" class="text-theme-primary" />
                <native:column class="flex-1 gap-0.5">
                    <native:text class="text-base font-semibold text-theme-on-surface">OpenCode service</native:text>
                    <native:text class="text-xs text-theme-on-surface-variant">
                        {{ match (true) {
                            $snapshot === null => 'Checking…',
                            ! $snapshot->openCodeInstalled => 'Not installed on this host',
                            $snapshot->openCodeUrl !== null => 'Running at '.$snapshot->openCodeUrl,
                            default => 'Stopped',
                        } }}
                    </native:text>
                </native:column>
                @if ($snapshot?->openCodeInstalled && $snapshot->openCodeUrl === null)
                    <native:button @press="startOpenCode" variant="primary" size="sm">Start</native:button>
                @elseif ($snapshot?->openCodeUrl !== null)
                    <native:icon ios="checkmark.circle.fill" android="check_circle" :size="22" class="text-theme-success" a11y-label="Running" />
                @endif
            </native:row>
            <native:divider />
            <native:row class="w-full items-center gap-3 py-3">
                <native:icon ios="desktopcomputer" android="desktop_windows" :size="24" class="text-theme-primary" />
                <native:column class="flex-1 gap-0.5">
                    <native:text class="text-base font-semibold text-theme-on-surface">Cosyra remote</native:text>
                    <native:text class="text-xs text-theme-on-surface-variant">Remote control daemon</native:text>
                </native:column>
                <native:button @press="startCosyra" variant="secondary" size="sm">Start</native:button>
            </native:row>
        </native:column>

        {{-- Custom commands --}}
        <native:column class="w-full gap-3 rounded-2xl bg-theme-surface p-4">
            <native:row class="w-full items-center justify-between">
                <native:text class="text-lg font-bold text-theme-on-surface">Custom commands</native:text>
                <native:button @press="startAddCommand" variant="ghost" size="sm" icon="plus">Add</native:button>
            </native:row>

            @forelse ($customCommands as $custom)
                <native:row native:key="command-{{ $custom->id }}" class="w-full items-center gap-2">
                    <native:pressable class="flex-1" @press="openCustomCommand({{ $custom->id }})">
                        <native:column class="w-full gap-0.5 py-1">
                            <native:text class="text-base font-semibold text-theme-on-surface">{{ $custom->name }}</native:text>
                            <native:text class="text-xs font-mono text-theme-on-surface-variant" max-lines="1">{{ \Illuminate\Support\Str::limit($custom->command, 80) }}</native:text>
                        </native:column>
                    </native:pressable>
                    <native:button @press="deleteCustomCommand({{ $custom->id }})" variant="ghost" size="sm" ios-icon="trash" android-icon="delete" a11y-label="Delete {{ $custom->name }}" />
                </native:row>
            @empty
                <native:text class="text-sm text-theme-on-surface-variant">
                    No custom commands yet. Add one to run it on {{ $hostName }} with a tap.
                </native:text>
            @endforelse
        </native:column>

        {{-- Power --}}
        <native:column class="w-full gap-3 rounded-2xl bg-theme-surface p-4">
            @if ($powerError !== null)
                <native:text class="text-sm text-theme-destructive">{{ $powerError }}</native:text>
            @endif
            <native:button class="w-full" @press="confirm('poweroff')" variant="destructive" ios-icon="power" android-icon="power_settings_new"
                :loading="$powerState === 'requested'" :disabled="$powerState !== ''">Power off {{ $hostName }}</native:button>
        </native:column>
    </native:column>
</native:scroll-view>
