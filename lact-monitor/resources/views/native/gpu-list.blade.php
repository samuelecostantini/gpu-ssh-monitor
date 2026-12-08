<native:top-bar :title="$hostName !== '' ? $hostName : 'GPUs'" subtitle="lact cli list-gpus" back />

<native:column class="w-full h-full bg-theme-background">
    @if ($loading)
        <native:column class="w-full flex-1 items-center justify-center gap-3">
            <native:activity-indicator />
            <native:text class="text-theme-on-surface-variant">Reading GPUs over SSH…</native:text>
        </native:column>
    @elseif ($error !== null)
        <native:column class="w-full flex-1 items-center justify-center gap-3 p-6">
            <native:icon name="exclamationmark.triangle.fill" :size="40" class="text-theme-destructive" />
            <native:text class="text-center text-theme-on-surface">{{ $error }}</native:text>
            <native:button @press="retry" variant="secondary" icon="arrow.clockwise">Retry</native:button>
        </native:column>
    @elseif ($gpus === [])
        <native:column class="w-full flex-1 items-center justify-center gap-3 p-6">
            <native:text class="text-lg text-theme-on-surface">No GPUs found</native:text>
            <native:text class="text-center text-theme-on-surface-variant">
                The lact daemon reported no GPUs. Is lactd running on this host?
            </native:text>
            <native:button @press="retry" variant="secondary" icon="arrow.clockwise">Retry</native:button>
        </native:column>
    @else
        <native:list class="w-full flex-1" separator>
            @foreach ($gpus as $gpu)
                <native:list-item native:key="gpu-{{ $gpu->index }}"
                    :headline="$gpu->name"
                    :supporting="$gpu->pciId . ($gpu->gpuType !== null ? ' · ' . $gpu->gpuType : '')"
                    :leadingMonogram="substr($gpu->name, 0, 1)"
                    @navigate="'/hosts/' . $hostId . '/gpus/' . $gpu->index" />
            @endforeach
        </native:list>
    @endif
</native:column>