{{-- Connection state, shared by the Monitor and Actions pages. --}}
@if ($powerState === 'off' || $powerState === 'accepted')
    <native:row class="w-full items-center gap-3 rounded-2xl bg-theme-surface p-4">
        <native:icon ios="power" android="power_settings_new" :size="24" class="text-theme-on-surface-variant" />
        <native:text class="flex-1 text-sm text-theme-on-surface">
            {{ $powerState === 'off' ? $hostName.' is powered off.' : $hostName.' is shutting down…' }}
        </native:text>
    </native:row>
@elseif ($fetchError !== null)
    <native:row class="w-full items-start gap-3 rounded-2xl bg-theme-destructive/15 p-4">
        <native:icon ios="wifi.slash" android="cloud_off" :size="20" class="text-theme-destructive" />
        <native:column class="flex-1 gap-0.5">
            <native:text class="text-sm font-semibold text-theme-destructive">{{ $snapshot === null ? 'Not connected' : 'Connection lost, showing the last reading' }}</native:text>
            <native:text class="text-xs text-theme-on-surface-variant">{{ $fetchError }}</native:text>
        </native:column>
    </native:row>
@elseif ($snapshot === null)
    <native:row class="w-full items-center gap-2">
        <native:activity-indicator />
        <native:text class="text-sm text-theme-on-surface-variant">Connecting to {{ $hostName }}…</native:text>
    </native:row>
@else
    <native:row class="w-full items-center justify-between gap-2">
        <native:row class="items-center gap-2">
            <native:column class="w-[8] h-[8] rounded-full bg-theme-success" />
            <native:text class="text-xs text-theme-on-surface-variant">Live · up {{ \App\Data\Format::duration($snapshot->uptimeSeconds) }}</native:text>
        </native:row>
        <native:text class="text-xs text-theme-on-surface-variant">{{ $lastUpdated }}</native:text>
    </native:row>
@endif
