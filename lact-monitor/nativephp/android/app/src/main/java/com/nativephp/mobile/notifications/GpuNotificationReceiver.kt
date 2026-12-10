package com.nativephp.mobile.notifications

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.util.Log
import com.nativephp.mobile.bridge.PHPBridge

/**
 * Fires on the one-shot refresh alarm: re-arms the next alarm FIRST (so a
 * slow or failing refresh can't stop the cycle), then runs the
 * `gpu:refresh-notifications` artisan command in PHP with no screen alive.
 *
 * `PHPBridge.runArtisan()` boots the headless runtime itself — including the
 * Context-only bridge functions this app registers — so nothing is wired up
 * here beyond the command name.
 */
class GpuNotificationReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (!GpuNotificationAlarmScheduler.isArmed(context)) {
            return
        }

        // Re-arm before the work: one failed cycle must not end the series.
        GpuNotificationAlarmScheduler.schedule(context)

        val pendingResult = goAsync()

        Thread {
            try {
                val output = PHPBridge.runArtisan(context, "gpu:refresh-notifications")

                if (output == null) {
                    Log.w(TAG, "gpu:refresh-notifications did not run (PHP unavailable)")
                }
            } catch (e: Exception) {
                Log.e(TAG, "gpu:refresh-notifications failed", e)
            } finally {
                pendingResult.finish()
            }
        }.apply {
            name = "gpu-notification-refresh"
            isDaemon = true
        }.start()
    }

    private companion object {
        const val TAG = "GpuNotificationReceiver"
    }
}