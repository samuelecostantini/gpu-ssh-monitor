@php
    $strata = $this->strata();
    $running = $this->runningPreset();
    $selected = $this->selectedPreset();
@endphp

@if ($noHost)
    <native:top-bar title="Home Lab Companion" subtitle="No lab host yet" />

    <native:column class="w-full flex-1 items-center justify-center gap-3 bg-theme-background p-6">
        <native:icon ios="desktopcomputer" android="dns" :size="48" class="text-theme-primary" />
        <native:text class="text-xl font-bold text-theme-on-surface">No lab host yet</native:text>
        <native:text class="text-center text-theme-on-surface-variant">
            Add the SSH details of your PC to watch its GPU and Strata, and to launch models from your phone.
        </native:text>
        <native:button @navigate="'/hosts/new'" variant="primary" icon="plus">Add host</native:button>
    </native:column>
@else
    <native:column class="w-full h-full bg-theme-background">
        <native:top-bar :title="$hostName" :subtitle="$hostEndpoint" />

        <native:pager horizontal :tabs="['Monitor', 'Actions', 'Settings']" :page="$tab" on-page-change="setTab" class="w-full flex-1">
            <native:column native:key="page-monitor" class="w-full h-full">
                @include('native.dashboard.monitor')
            </native:column>

            <native:column native:key="page-actions" class="w-full h-full">
                @include('native.dashboard.actions')
            </native:column>

            <native:column native:key="page-settings" class="w-full h-full">
                @include('native.dashboard.settings')
            </native:column>
        </native:pager>
    </native:column>

    @include('native.dashboard.confirm-sheet')
    @include('native.dashboard.terminal')
    @include('native.dashboard.add-command')
@endif
