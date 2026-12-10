<native:top-bar title="Notification Settings" back />

<native:scroll-view class="w-full flex-1 bg-theme-background">
    <native:column class="w-full gap-4 p-4">

        <native:row class="w-full items-center justify-between">
            <native:column class="flex-1 gap-0.5 pr-4">
                <native:text class="text-theme-on-surface">GPU notifications</native:text>
                <native:text class="text-sm text-theme-on-surface-variant">
                    Keep a persistent notification per subscribed GPU, refreshed in the background
                </native:text>
            </native:column>
            <native:toggle :value="$status['enabled']" @change="toggleNotifications" />
        </native:row>

        @if (! $status['permissionGranted'])
            <native:text class="text-sm text-theme-destructive">
                Notification permission is not granted — enable notifications for the app in Android settings.
            </native:text>
        @endif

        @foreach ($hosts as $host)
            <native:column class="w-full gap-2">
                <native:text class="text-lg font-semibold text-theme-on-surface">{{ $host->name }}</native:text>
                <native:text class="text-sm text-theme-on-surface-variant">{{ $host->endpointLabel() }}</native:text>

                @if (! empty($gpusByHost[$host->id]))
                    <native:list class="w-full" separator>
                        @foreach ($gpusByHost[$host->id] as $gpu)
                            <native:list-item native:key="gpu-{{ $host->id }}-{{ $gpu->index }}"
                                :headline="$gpu->name"
                                :supporting="$gpu->pciId"
                                :trailingSwitch="$host->notifiedGpus->contains('pci_id', $gpu->pciId)"
                                on-trailing-change="setGpuSubscription({{ $host->id }}, {{ $gpu->index }})" />
                        @endforeach
                    </native:list>
                @else
                    <native:text class="text-sm text-theme-on-surface-variant">
                        No GPUs reported — the host could not be reached, or lactd is not running.
                    </native:text>
                @endif
            </native:column>
        @endforeach

    </native:column>
</native:scroll-view>