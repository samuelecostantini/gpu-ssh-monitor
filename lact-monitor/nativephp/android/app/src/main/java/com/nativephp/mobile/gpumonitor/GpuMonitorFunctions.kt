package com.nativephp.mobile.gpumonitor

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.os.Handler
import android.os.Looper
import androidx.activity.result.contract.ActivityResultContracts
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity
import com.nativephp.mobile.bridge.BridgeError
import com.nativephp.mobile.bridge.BridgeFunction
import org.json.JSONException
import org.json.JSONObject
import java.io.File

/**
 * `GpuMonitor.*` bridge functions: the app's own switch for the permanent
 * GPU notification. PHP side: `App\Services\GpuStatusNotification`.
 */
object GpuMonitorFunctions {
    /**
     * Store the host and start the service, asking for the notification
     * permission first when it is missing.
     * Parameters: handoff - path of an app-private JSON file with the host's
     * details, deleted once read. Never pass credentials as parameters:
     * debug builds log those.
     * Returns: permitted - whether notifications were already allowed
     */
    class Start(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val path = parameters["handoff"] as? String ?: throw BridgeError.InvalidParameters("handoff is required")
            val store = MonitorConfigStore(activity)
            val config = readHandoff(File(path))

            store.save(config.copy(hostKey = store.load()?.takeIf { it.sameServer(config) }?.hostKey))

            val permitted = ContextCompat.checkSelfPermission(activity, Manifest.permission.POST_NOTIFICATIONS) ==
                PackageManager.PERMISSION_GRANTED

            if (permitted) {
                GpuMonitorService.start(activity)
            } else {
                Handler(Looper.getMainLooper()).post(::askPermission)
            }

            return mapOf("permitted" to permitted)
        }

        private fun readHandoff(file: File): MonitorConfig {
            if (!file.canonicalPath.startsWith(activity.dataDir.canonicalPath + File.separator) || !file.isFile) {
                throw BridgeError.InvalidParameters("handoff is not an app-private file")
            }

            return try {
                MonitorConfig.fromJson(JSONObject(file.readText()))
            } catch (e: JSONException) {
                throw BridgeError.InvalidParameters("handoff is incomplete")
            } finally {
                file.delete()
            }
        }

        private fun askPermission() {
            activity.activityResultRegistry
                .register("gpu-monitor-permission", ActivityResultContracts.RequestPermission()) { granted ->
                    if (granted) GpuMonitorService.start(activity) else GpuMonitorService.stop(activity)
                }
                .launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    /** Remove the notification and forget the stored host. */
    class Stop(private val context: Context) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            GpuMonitorService.stop(context)

            return mapOf("enabled" to false)
        }
    }

    /** Returns: enabled - whether the notification is switched on */
    class Status(private val context: Context) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> =
            mapOf("enabled" to MonitorConfigStore(context).exists())
    }
}
