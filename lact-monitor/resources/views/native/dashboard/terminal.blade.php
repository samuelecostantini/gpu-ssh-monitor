@php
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
                ? 'Done'
                : 'Failed with exit code '.$actionExitCode,
            'failed' => 'Could not start'.($actionError !== null ? ': '.$actionError : ''),
            'lost' => 'Connection lost. The command keeps running on the host.',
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
            @if ($actionStatus === 'lost')
                <native:button @press="reconnectAction" variant="primary" size="sm">Reconnect</native:button>
            @endif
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
