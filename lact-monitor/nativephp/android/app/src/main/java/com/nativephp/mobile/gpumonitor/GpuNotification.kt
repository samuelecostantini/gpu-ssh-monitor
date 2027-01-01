package com.nativephp.mobile.gpumonitor

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.view.View
import android.widget.RemoteViews
import androidx.core.app.NotificationCompat
import com.nativephp.mobile.R
import com.nativephp.mobile.ui.MainActivity

/**
 * Draws the permanent notification: temperature, VRAM, power and the model
 * when collapsed, bars and the remaining readings when expanded.
 */
class GpuNotification(private val context: Context) {
    fun createChannel() {
        val channel = NotificationChannel(CHANNEL_ID, "GPU status", NotificationManager.IMPORTANCE_LOW).apply {
            description = "Live GPU temperature, VRAM, power and loaded model"
            setShowBadge(false)
        }

        context.getSystemService(NotificationManager::class.java).createNotificationChannel(channel)
    }

    /**
     * @param reading the newest reading, null before the first one
     * @param problem why there is no fresher reading, null while all is well
     */
    fun build(hostName: String, reading: GpuReading?, problem: String?): Notification {
        val title = when {
            problem != null -> problem
            reading != null -> reading.headline()
            else -> "Connecting to $hostName…"
        }
        val text = when {
            problem != null -> if (reading != null) "Last: ${reading.headline()}" else hostName
            else -> reading?.modelLine().orEmpty()
        }

        val builder = NotificationCompat.Builder(context, CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_gpu_monitor)
            .setColor(context.getColor(R.color.gpu_monitor_accent))
            .setContentTitle(title)
            .setContentText(text)
            .setSubText(hostName)
            .setOngoing(true)
            .setOnlyAlertOnce(true)
            .setShowWhen(false)
            .setSilent(true)
            .setCategory(NotificationCompat.CATEGORY_STATUS)
            .setVisibility(NotificationCompat.VISIBILITY_PUBLIC)
            .setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE)
            .setContentIntent(openApp())
            .addAction(0, "Refresh", serviceIntent(GpuMonitorService.ACTION_REFRESH))
            .addAction(0, "Turn off", serviceIntent(GpuMonitorService.ACTION_STOP))

        if (reading != null && problem == null) {
            builder
                .setStyle(NotificationCompat.DecoratedCustomViewStyle())
                .setCustomBigContentView(expanded(reading))
        }

        return builder.build()
    }

    private fun expanded(reading: GpuReading): RemoteViews =
        RemoteViews(context.packageName, R.layout.notification_gpu_expanded).apply {
            line(R.id.gpu_headline, reading.headline() + if (reading.throttling) " · throttled" else "")
            line(R.id.gpu_model, reading.modelLine())
            line(R.id.gpu_strata, reading.strataLine())
            line(R.id.gpu_temperatures, reading.temperatureLine())
            line(R.id.gpu_details, reading.detailLine())
            meter(R.id.gpu_vram_row, R.id.gpu_vram_bar, R.id.gpu_vram_text, reading.vramUsedMiB, reading.vramTotalMiB, reading.vram())
            meter(
                R.id.gpu_power_row, R.id.gpu_power_bar, R.id.gpu_power_text, reading.powerW, reading.powerCapW,
                "${reading.powerW}" + (reading.powerCapW?.let { "/$it" } ?: "") + " W",
            )
            meter(R.id.gpu_load_row, R.id.gpu_load_bar, R.id.gpu_load_text, reading.busyPercent, 100, "${reading.busyPercent}%")
        }

    private fun RemoteViews.line(id: Int, text: String?) {
        setTextViewText(id, text.orEmpty())
        setViewVisibility(id, if (text.isNullOrEmpty()) View.GONE else View.VISIBLE)
    }

    private fun RemoteViews.meter(row: Int, bar: Int, label: Int, value: Int?, max: Int?, text: String?) {
        setViewVisibility(row, if (value == null) View.GONE else View.VISIBLE)
        setViewVisibility(bar, if (max == null) View.INVISIBLE else View.VISIBLE)
        setProgressBar(bar, max ?: 100, value ?: 0, false)
        setTextViewText(label, text.orEmpty())
    }

    private fun openApp(): PendingIntent = PendingIntent.getActivity(
        context,
        0,
        Intent(context, MainActivity::class.java)
            .setAction(Intent.ACTION_MAIN)
            .addCategory(Intent.CATEGORY_LAUNCHER)
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK),
        PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
    )

    private fun serviceIntent(action: String): PendingIntent = PendingIntent.getService(
        context,
        action.hashCode(),
        Intent(context, GpuMonitorService::class.java).setAction(action),
        PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
    )

    private companion object {
        const val CHANNEL_ID = "gpu_status"
    }
}
