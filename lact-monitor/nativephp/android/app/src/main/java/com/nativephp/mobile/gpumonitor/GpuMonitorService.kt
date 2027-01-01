package com.nativephp.mobile.gpumonitor

import android.app.NotificationManager
import android.app.Service
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder
import android.os.PowerManager
import android.util.Log
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import java.util.concurrent.Executors
import java.util.concurrent.ScheduledFuture
import java.util.concurrent.TimeUnit

/**
 * Keeps the GPU notification live, also while the app is closed.
 *
 * Polls over its own SSH connection, without booting PHP. Nobody reads a
 * notification on a dark screen, so polling stops with the screen and picks
 * up the moment it turns on.
 */
class GpuMonitorService : Service() {
    /** Everything below that is not final is only touched on this thread. */
    private val worker = Executors.newSingleThreadScheduledExecutor { Thread(it, "gpu-monitor") }

    private lateinit var store: MonitorConfigStore
    private lateinit var notification: GpuNotification

    private var config: MonitorConfig? = null
    private var probe: SshProbe? = null
    private var reading: GpuReading? = null
    private var failures = 0
    private var next: ScheduledFuture<*>? = null

    private val screenReceiver = object : BroadcastReceiver() {
        override fun onReceive(context: Context, intent: Intent) {
            when (intent.action) {
                Intent.ACTION_SCREEN_ON -> onWorker { poll() }
                Intent.ACTION_SCREEN_OFF -> onWorker { pause() }
            }
        }
    }

    override fun onCreate() {
        super.onCreate()
        store = MonitorConfigStore(this)
        notification = GpuNotification(this).apply { createChannel() }

        ContextCompat.registerReceiver(
            this,
            screenReceiver,
            IntentFilter(Intent.ACTION_SCREEN_ON).apply { addAction(Intent.ACTION_SCREEN_OFF) },
            ContextCompat.RECEIVER_NOT_EXPORTED,
        )
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        val stored = if (intent?.action == ACTION_STOP) null else store.load()

        // Android requires this call after startForegroundService(), even
        // when the service is about to stop.
        ServiceCompat.startForeground(
            this,
            NOTIFICATION_ID,
            notification.build(stored?.name ?: "your PC", null, null),
            if (Build.VERSION.SDK_INT >= 34) ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE else 0,
        )

        if (stored == null) {
            store.clear()
            ServiceCompat.stopForeground(this, ServiceCompat.STOP_FOREGROUND_REMOVE)
            stopSelf()

            return START_NOT_STICKY
        }

        onWorker {
            if (stored.copy(hostKey = null) != config?.copy(hostKey = null)) {
                use(stored)
            }
            failures = 0
            poll()
        }

        return START_STICKY
    }

    override fun onDestroy() {
        unregisterReceiver(screenReceiver)
        onWorker { probe?.close() }
        worker.shutdown()
        super.onDestroy()
    }

    override fun onBind(intent: Intent?): IBinder? = null

    private fun onWorker(task: () -> Unit) {
        if (worker.isShutdown) return

        worker.execute {
            try {
                task()
            } catch (e: Exception) {
                Log.e(TAG, "Monitor task failed", e)
            }
        }
    }

    private fun use(newConfig: MonitorConfig) {
        probe?.close()
        config = newConfig
        reading = null
        probe = SshProbe(newConfig) { key ->
            // Only pin for a host that is still the one being watched.
            store.load()?.takeIf { it.sameServer(newConfig) }?.let { store.save(it.copy(hostKey = key)) }
        }
    }

    private fun poll() {
        next?.cancel(false)
        val probe = probe ?: return

        try {
            reading = probe.read()
            failures = 0
            show(null)
        } catch (e: ProbeException) {
            failures++
            Log.w(TAG, "${e.message} (${e.cause?.javaClass?.simpleName}: ${e.cause?.message})")
            // One missed poll is normal when the phone changes network.
            if (failures > 1 || reading == null) show(e.message)
        }

        if (getSystemService(PowerManager::class.java).isInteractive) {
            val delay = if (failures <= 1) INTERVAL_S else minOf(INTERVAL_S shl minOf(failures - 1, 4), MAX_BACKOFF_S)
            next = worker.schedule({ onWorker { poll() } }, delay, TimeUnit.SECONDS)
        } else {
            pause()
        }
    }

    private fun pause() {
        next?.cancel(false)
        probe?.close()
    }

    private fun show(problem: String?) {
        // A poll may finish after the user turned the notification off.
        if (!store.exists()) return

        getSystemService(NotificationManager::class.java)
            .notify(NOTIFICATION_ID, notification.build(config?.name.orEmpty(), reading, problem))
    }

    companion object {
        const val ACTION_REFRESH = "com.nativephp.mobile.gpumonitor.REFRESH"
        const val ACTION_STOP = "com.nativephp.mobile.gpumonitor.STOP"

        private const val TAG = "GpuMonitor"
        private const val NOTIFICATION_ID = 4810
        private const val INTERVAL_S = 5L
        private const val MAX_BACKOFF_S = 60L

        fun start(context: Context) {
            ContextCompat.startForegroundService(context, Intent(context, GpuMonitorService::class.java))
        }

        fun stop(context: Context) {
            MonitorConfigStore(context).clear()
            context.stopService(Intent(context, GpuMonitorService::class.java))
        }
    }
}
