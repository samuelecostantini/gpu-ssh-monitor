package com.nativephp.mobile.gpumonitor

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent

/** Brings the notification back after a reboot or an app update. */
class GpuMonitorRestartReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        val restarts = intent.action == Intent.ACTION_BOOT_COMPLETED || intent.action == Intent.ACTION_MY_PACKAGE_REPLACED

        if (restarts && MonitorConfigStore(context).exists()) {
            GpuMonitorService.start(context)
        }
    }
}
