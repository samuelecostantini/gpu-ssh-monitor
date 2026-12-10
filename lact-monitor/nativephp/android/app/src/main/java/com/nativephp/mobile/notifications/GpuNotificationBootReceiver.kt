package com.nativephp.mobile.notifications

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent

/**
 * Re-arms the refresh alarm after a reboot, but only when the feature is
 * armed (marker file present). Alarms do not survive reboots, so without
 * this the notifications would freeze at their last stats until the app
 * next opens.
 */
class GpuNotificationBootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action != Intent.ACTION_BOOT_COMPLETED) {
            return
        }

        if (GpuNotificationAlarmScheduler.isArmed(context)) {
            GpuNotificationAlarmScheduler.schedule(context)
        }
    }
}