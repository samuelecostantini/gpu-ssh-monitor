<native:scroll-view class="w-full flex-1">
    <native:column class="w-full gap-4 p-4">
        <native:column class="w-full gap-3 rounded-2xl bg-theme-surface p-4">
            <native:row class="w-full items-center justify-between gap-3">
                <native:column class="flex-1 gap-0.5">
                    <native:text class="text-base font-semibold text-theme-on-surface">GPU notification</native:text>
                    <native:text class="text-sm text-theme-on-surface-variant">
                        Keeps temperature, VRAM, power and the loaded model in the notification shade, even with the app closed. Expand it for more.
                    </native:text>
                </native:column>
                <native:toggle :value="$notificationEnabled" :disabled="! $notificationAvailable" @change="toggleNotification" a11y-label="GPU notification" />
            </native:row>
            <native:text class="text-xs text-theme-on-surface-variant">
                {{ $notificationAvailable
                    ? 'Updates every few seconds while the screen is on and pauses when it is off, to save battery.'
                    : 'Only available in the Android app.' }}
            </native:text>
        </native:column>

        <native:column class="w-full gap-3 rounded-2xl bg-theme-surface p-4">
            <native:row class="w-full items-center justify-between gap-3">
                <native:column class="flex-1 gap-0.5">
                    <native:text class="text-base font-semibold text-theme-on-surface">{{ $hostName }}</native:text>
                    <native:text class="text-sm text-theme-on-surface-variant">{{ $hostEndpoint }}</native:text>
                </native:column>
                <native:button @navigate="'/hosts/'.$hostId" variant="secondary" size="sm" icon="pencil">Edit</native:button>
            </native:row>
            <native:button class="w-full" @press="confirm('forget')" variant="ghost">Forget host</native:button>
        </native:column>
    </native:column>
</native:scroll-view>
