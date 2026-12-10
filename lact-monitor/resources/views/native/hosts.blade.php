<native:top-bar title="Lact Monitor" subtitle="GPU monitoring over SSH">
    <native:top-bar-action id="settings" icon="settings" label="Settings" url="/settings" />
</native:top-bar>

<native:column class="w-full h-full bg-theme-background">
    @if ($hosts->isEmpty())
        <native:column class="w-full flex-1 items-center justify-center gap-3 p-6">
            <native:text class="text-xl font-bold text-theme-on-surface">No hosts yet</native:text>
            <native:text class="text-center text-theme-on-surface-variant">
                Add an SSH host running the lact daemon — reachable over Tailscale — to start monitoring your GPUs.
            </native:text>
            <native:button @navigate="'/hosts/new'" variant="primary" icon="plus">Add host</native:button>
        </native:column>
    @else
        <native:list class="w-full flex-1" separator>
            @foreach ($hosts as $host)
                <native:list-item native:key="host-{{ $host->id }}"
                    :headline="$host->name"
                    :supporting="$host->endpointLabel()"
                    :leadingMonogram="strtoupper(substr($host->name, 0, 1))"
                    @navigate="'/hosts/' . $host->id . '/gpus'"
                    trailingIconButton="pencil" trailing-a11y-label="Edit host"
                    on-trailing-press="editHost({{ $host->id }})"
                    :trailing-actions="[['method' => 'remove('.$host->id.')', 'label' => 'Delete', 'icon' => 'trash', 'role' => 'destructive']]" />
            @endforeach
        </native:list>

        <native:fab icon="plus" @navigate="'/hosts/new'" />
    @endif
</native:column>