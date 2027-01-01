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
                    native:model.debounce.300ms="commandName" />

                <native:outlined-text-input class="w-full" label="Command" placeholder="tar -czf /tmp/config.tgz /etc"
                    multiline native:model.debounce.300ms="commandText" />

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
