@php
    $busy = $strata->active > 0 ? ' It is answering a request right now, which will be cut off.' : '';

    [$question, $detail, $confirmLabel] = match ($confirming) {
        'launch' => [
            'Switch to '.($selected?->name ?? 'this preset').'?',
            'Strata stops '.($running?->name ?? 'the running model').' and loads the new one. This can take a few minutes.'.$busy,
            'Switch model',
        ],
        'stop' => ['Stop Strata?', 'The model is unloaded and its VRAM is freed.'.$busy, 'Stop Strata'],
        'poweroff' => [
            'Power off '.$hostName.'?',
            'You cannot turn it back on from this app.'.($strata->isUp() ? ' Strata is running and will be stopped.'.$busy : ''),
            'Power off',
        ],
        'forget' => ['Forget '.$hostName.'?', 'Its SSH details are deleted from this phone. Nothing changes on the PC.', 'Forget host'],
        default => ['', '', ''],
    };
@endphp
<native:bottom-sheet :visible="$confirming !== ''" detents="fit" @dismiss="cancelConfirm">
    <native:column class="w-full gap-3 p-6">
        <native:text class="text-xl font-bold text-theme-on-surface">{{ $question }}</native:text>
        <native:text class="text-theme-on-surface-variant">{{ $detail }}</native:text>
        <native:button class="w-full" @press="confirmed" :variant="$confirming === 'launch' ? 'primary' : 'destructive'">{{ $confirmLabel }}</native:button>
        <native:button class="w-full" @press="cancelConfirm" variant="ghost">Cancel</native:button>
    </native:column>
</native:bottom-sheet>
