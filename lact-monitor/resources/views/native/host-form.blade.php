<native:top-bar :title="$hostId === null ? 'Add host' : 'Edit host'" back />

<native:scroll-view class="w-full flex-1 bg-theme-background">
    <native:column class="w-full gap-4 p-4">

        <native:outlined-text-input class="w-full" label="Name" placeholder="Gaming PC"
            native:model.debounce.300ms="name" />

        <native:outlined-text-input class="w-full" label="Host" placeholder="100.101.102.103 or tailscale-name"
            autocapitalize="none" native:model.debounce.300ms="host" />

        <native:outlined-text-input class="w-full" label="Username" placeholder="samuele"
            autocapitalize="none" native:model.debounce.300ms="user" />

        <native:outlined-text-input class="w-full" label="Port" placeholder="22" keyboard="number"
            native:model.debounce.300ms="port" />

        <native:outlined-text-input class="w-full" label="Password" placeholder="SSH password"
            secure keyboard="password" native:model.debounce.300ms="password" />

        <native:row class="w-full items-center justify-between">
            <native:column class="flex-1 gap-0.5">
                <native:text class="text-theme-on-surface">Use sudo</native:text>
                <native:text class="text-sm text-theme-on-surface-variant">
                    Run lact with sudo -n (needed when the daemon socket is root-only)
                </native:text>
            </native:column>
            <native:toggle native:model.debounce.300ms="useSudo" />
        </native:row>

        @if ($error !== null)
            <native:text class="text-theme-destructive">{{ $error }}</native:text>
        @endif

        @if ($testResult !== null)
            <native:text class="{{ $testResultKind === 'ok' ? 'text-theme-success' : ($testResultKind === 'warn' ? 'text-theme-accent' : 'text-theme-destructive') }}">
                {{ $testResult }}
            </native:text>
        @endif

        <native:button class="w-full" @press="save" variant="primary" :loading="$testing">
            {{ $hostId === null ? 'Add host' : 'Save changes' }}
        </native:button>

        <native:button class="w-full" @press="testConnection" variant="secondary" :disabled="$testing" :loading="$testing">
            Test connection
        </native:button>

        @if ($hostId !== null)
            <native:button class="w-full" @press="delete" variant="destructive">Delete host</native:button>
        @endif

    </native:column>
</native:scroll-view>