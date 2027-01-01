package com.nativephp.mobile.gpumonitor

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Log
import org.json.JSONObject
import java.io.File
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/** The host the notification watches, and how to log in to it. */
data class MonitorConfig(
    val name: String,
    val host: String,
    val port: Int,
    val user: String,
    val password: String,
    val useSudo: Boolean,
    /** The server's public key, pinned on the first connection. */
    val hostKey: String? = null,
) {
    fun sameServer(other: MonitorConfig): Boolean = host == other.host && port == other.port

    fun toJson(): JSONObject = JSONObject()
        .put("name", name)
        .put("host", host)
        .put("port", port)
        .put("user", user)
        .put("password", password)
        .put("useSudo", useSudo)
        .put("hostKey", hostKey)

    companion object {
        fun fromJson(json: JSONObject): MonitorConfig = MonitorConfig(
            name = json.getString("name"),
            host = json.getString("host"),
            port = json.getInt("port"),
            user = json.getString("user"),
            password = json.getString("password"),
            useSudo = json.optBoolean("useSudo"),
            hostKey = json.optString("hostKey").ifEmpty { null },
        )
    }
}

/**
 * Keeps the [MonitorConfig] encrypted under a key that never leaves the
 * Android Keystore, outside of backups. A stored config is also what "the
 * notification is on" means: the service runs exactly while there is one.
 */
class MonitorConfigStore(context: Context) {
    private val file = File(context.noBackupFilesDir, "gpu_monitor.bin")

    fun exists(): Boolean = file.exists()

    fun clear() {
        file.delete()
    }

    fun load(): MonitorConfig? {
        if (!file.exists()) return null

        return try {
            val blob = file.readBytes()
            val cipher = Cipher.getInstance(TRANSFORMATION)
            cipher.init(Cipher.DECRYPT_MODE, secretKey(), GCMParameterSpec(128, blob, 0, IV_LENGTH))
            val json = String(cipher.doFinal(blob, IV_LENGTH, blob.size - IV_LENGTH), Charsets.UTF_8)
            MonitorConfig.fromJson(JSONObject(json))
        } catch (e: Exception) {
            // Keystore key gone or file damaged: it can never be read again.
            Log.w("GpuMonitor", "Stored monitor config is unreadable: ${e.javaClass.simpleName}")
            clear()
            null
        }
    }

    fun save(config: MonitorConfig) {
        val cipher = Cipher.getInstance(TRANSFORMATION)
        cipher.init(Cipher.ENCRYPT_MODE, secretKey())
        val blob = cipher.iv + cipher.doFinal(config.toJson().toString().toByteArray(Charsets.UTF_8))

        val temporary = File(file.parentFile, "${file.name}.tmp")
        temporary.writeBytes(blob)
        check(temporary.renameTo(file)) { "Could not save the monitor config" }
    }

    private fun secretKey(): SecretKey {
        val keystore = KeyStore.getInstance(KEYSTORE).apply { load(null) }
        (keystore.getKey(KEY_ALIAS, null) as? SecretKey)?.let { return it }

        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, KEYSTORE).run {
            init(
                KeyGenParameterSpec.Builder(KEY_ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                    .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                    .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                    .setKeySize(256)
                    .build(),
            )
            generateKey()
        }
    }

    private companion object {
        const val KEYSTORE = "AndroidKeyStore"
        const val KEY_ALIAS = "gpu_monitor_config"
        const val TRANSFORMATION = "AES/GCM/NoPadding"
        const val IV_LENGTH = 12
    }
}
