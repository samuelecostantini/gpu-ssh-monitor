package com.nativephp.mobile.notifications

import android.app.AlarmManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.os.SystemClock
import java.io.File

/**
 * Arms the one-shot alarm that drives background GPU notification refreshes.
 *
 * The "armed" master-toggle state lives in a marker file under filesDir, not
 * in the database: the headless PHP booted by the receiver must never
 * re-post notifications after the user turned the feature off, and the
 * marker is the single source of truth both sides check.
 *
 * Alarms are one-shot (`setExactAndAllowWhileIdle`) — each firing re-arms the
 * next one — because Doze batches repeat alarms unpredictably and a missed
 * cycle would stale every notification.
 */
object GpuNotificationAlarmScheduler {
    /** Refresh cadence while armed. */
    const val INTERVAL_MS = 60_000L

    private const val PREFS = "gpu_notifications"

    /** PendingIntent request code for the refresh alarm. */
    const val ALARM_REQUEST_CODE = 4801

    private fun markerFile(context: Context): File =
        File(context.applicationContext.filesDir, "gpu_notifications.armed")

    /** Whether background refreshes are armed (master toggle on). */
    fun isArmed(context: Context): Boolean = markerFile(context).exists()

    /**
     * Arm the feature: write the marker and schedule the first refresh about
     * one interval out. Idempotent — re-arming while already armed just moves
     * the next firing.
     */
    fun schedule(context: Context) {
        val appContext = context.applicationContext
        markerFile(appContext).takeIf { !it.exists() }?.createNewFile()

        val alarmManager = appContext.getSystemService(Context.ALARM_SERVICE) as AlarmManager
        alarmManager.setExactAndAllowWhileIdle(
            AlarmManager.ELAPSED_REALTIME_WAKEUP,
            SystemClock.elapsedRealtime() + INTERVAL_MS,
            refreshPendingIntent(appContext),
        )
    }

    /** Disarm: remove the marker and cancel any pending alarm. Idempotent. */
    fun cancel(context: Context) {
        val appContext = context.applicationContext
        markerFile(appContext).takeIf { it.exists() }?.delete()

        val alarmManager = appContext.getSystemService(Context.ALARM_SERVICE) as AlarmManager
        alarmManager.cancel(refreshPendingIntent(appContext))
    }

    fun refreshPendingIntent(context: Context): PendingIntent {
        val intent = Intent(context, GpuNotificationReceiver::class.java).apply {
            action = ACTION_REFRESH
        }

        return PendingIntent.getBroadcast(
            context,
            ALARM_REQUEST_CODE,
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )
    }

    const val ACTION_REFRESH = "com.nativephp.mobile.notifications.GPU_REFRESH"

    /**
     * Whether exact alarms may fire — on API 33+ the user can revoke
     * SCHEDULE_EXACT_ALARM; USE_EXACT_ALARM (sideloaded apps) keeps it true.
     * When false the alarm silently never fires and the feature degrades to
     * refresh-only-while-the-app-is-open.
     */
    fun canScheduleExactAlarms(context: Context): Boolean {
        val alarmManager = context.getSystemService(Context.ALARM_SERVICE) as AlarmManager

        return alarmManager.canScheduleExactAlarms()
    }
}