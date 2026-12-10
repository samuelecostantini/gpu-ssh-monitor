package com.nativephp.mobile.notifications

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Handler
import android.os.Looper
import androidx.activity.result.ActivityResultLauncher
import androidx.activity.result.contract.ActivityResultContracts
import androidx.core.app.ActivityCompat
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity
import com.nativephp.mobile.R
import com.nativephp.mobile.bridge.BridgeError
import com.nativephp.mobile.bridge.BridgeFunction
import com.nativephp.mobile.ui.MainActivity

/**
 * Notifications.* bridge functions — Lact Monitor's built-in GPU monitoring
 * notifications (no plugin). Android-only: there is no iOS twin.
 *
 * Registered in `BridgeFunctionRegistration.kt` next to the core functions.
 * Everything except `RequestPermission` is Context-only, so the headless PHP
 * booted by `PHPBridge.runArtisan()` (the background alarm receiver) can post
 * and cancel notifications with no screen alive.
 */
object NotificationFunctions {
    /** The single channel every GPU notification posts to. */
    const val CHANNEL_ID = "gpu_monitoring"

    private const val TAG = "NotificationFunctions"

    /** Creates the channel on first use; Android ignores re-creation. */
    fun ensureChannel(context: Context) {
        val manager = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager

        if (manager.getNotificationChannel(CHANNEL_ID) == null) {
            val channel = NotificationChannel(
                CHANNEL_ID,
                "GPU monitoring",
                NotificationManager.IMPORTANCE_DEFAULT,
            ).apply {
                description = "Persistent stats for the GPUs you subscribed to"
                setShowBadge(false)
                enableVibration(false)
                setSound(null, null)
            }

            manager.createNotificationChannel(channel)
        }
    }

    /**
     * Ask Android for the POST_NOTIFICATIONS runtime permission (API 33+,
     * the app's minSdk, so this always applies). Needs the Activity to show
     * the system prompt; runs on the main thread.
     */
    class RequestPermission(private val activity: FragmentActivity) : BridgeFunction {
        private var launcher: ActivityResultLauncher<String>? = null

        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            if (isGranted(activity)) {
                return mapOf("granted" to true)
            }

            Handler(Looper.getMainLooper()).post {
                val resultLauncher = launcher ?: activity.activityResultRegistry
                    .register("gpu-monitor.notifications-permission", ActivityResultContracts.RequestPermission()) { }
                    .also { launcher = it }

                resultLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
            }

            return mapOf("granted" to false, "requested" to true)
        }
    }

    /**
     * Whether notifications are currently allowed: runtime permission
     * granted, the app's notifications enabled in system settings, and the
     * user's master toggle on (the armed marker). PHP polls this before any
     * SSH work, so master-off never re-posts even mid-cycle.
     */
    class AreEnabled(private val context: Context) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            ensureChannel(context)

            val permissionGranted = isGranted(context)
            val armed = GpuNotificationAlarmScheduler.isArmed(context)
            val enabled = permissionGranted && NotificationManagerCompat.from(context).areNotificationsEnabled()

            return mapOf(
                "enabled" to enabled,
                "permissionGranted" to permissionGranted,
                "armed" to armed,
            )
        }
    }

    /**
     * Arm or disarm background refreshes (the master toggle). Arming writes
     * the marker and schedules the first one-shot alarm; disarming removes
     * both. Idempotent in both directions.
     * Parameters: enabled (bool)
     */
    class SetBackgroundRefresh(private val context: Context) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val enabled = parameters["enabled"] as? Boolean
                ?: throw BridgeError.InvalidParameters("enabled is required")

            if (enabled) {
                GpuNotificationAlarmScheduler.schedule(context)
            } else {
                GpuNotificationAlarmScheduler.cancel(context)
            }

            return mapOf("armed" to enabled)
        }
    }

    /**
     * Post or refresh one persistent notification.
     * Parameters: id (int), title, subtitle?, text, expandedText?, ongoing (bool?)
     */
    class Upsert(private val context: Context) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val id = (parameters["id"] as? Number)?.toInt()
                ?: throw BridgeError.InvalidParameters("id is required")
            val title = parameters["title"] as? String ?: ""
            val text = parameters["text"] as? String ?: ""
            val subtitle = parameters["subtitle"] as? String
            val expandedText = parameters["expandedText"] as? String
            val ongoing = parameters["ongoing"] as? Boolean ?: false

            ensureChannel(context)

            val builder = NotificationCompat.Builder(context, CHANNEL_ID)
                .setSmallIcon(R.drawable.ic_gpu_monitor)
                .setContentTitle(title)
                .setContentText(text)
                .setStyle(NotificationCompat.BigTextStyle().bigText(expandedText?.ifBlank { text } ?: text))
                // Periodic refreshes must not re-alert or buzz.
                .setOnlyAlertOnce(true)
                .setAutoCancel(!ongoing)
                .setContentIntent(appLaunchIntent(context))

            if (subtitle != null && subtitle.isNotBlank()) {
                builder.setSubText(subtitle)
            }

            if (ongoing) {
                builder.setOngoing(true)
                builder.setPriority(NotificationCompat.PRIORITY_LOW)
                builder.setCategory(NotificationCompat.CATEGORY_SERVICE)
            }

            return try {
                NotificationManagerCompat.from(context).notify(id, builder.build())
                PostedNotifications.remember(context, id)
                mapOf("posted" to true)
            } catch (e: SecurityException) {
                // POST_NOTIFICATIONS not granted — the caller checks
                // AreEnabled before subscribing, so this is a race, not a bug.
                mapOf("posted" to false, "error" to (e.message ?: "notification permission denied"))
            }
        }
    }

    /** Dismiss one notification. Parameters: id (int). */
    class Cancel(private val context: Context) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val id = (parameters["id"] as? Number)?.toInt()
                ?: throw BridgeError.InvalidParameters("id is required")

            NotificationManagerCompat.from(context).cancel(id)
            PostedNotifications.forget(context, id)

            return mapOf("cancelled" to true)
        }
    }

    /** Dismiss every notification the app has posted (master switch off). */
    class CancelAll(private val context: Context) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val manager = NotificationManagerCompat.from(context)

            for (id in PostedNotifications.all(context)) {
                manager.cancel(id)
            }
            PostedNotifications.clear(context)

            return mapOf("cancelled" to true)
        }
    }

    private fun isGranted(context: Context): Boolean {
        return ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) ==
            PackageManager.PERMISSION_GRANTED
    }

    private fun appLaunchIntent(context: Context): PendingIntent {
        val intent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
        }

        return PendingIntent.getActivity(
            context,
            0,
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )
    }
}