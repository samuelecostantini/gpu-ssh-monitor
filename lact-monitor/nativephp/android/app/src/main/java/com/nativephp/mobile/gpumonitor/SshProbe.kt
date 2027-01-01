package com.nativephp.mobile.gpumonitor

import com.jcraft.jsch.ChannelExec
import com.jcraft.jsch.HostKey
import com.jcraft.jsch.HostKeyRepository
import com.jcraft.jsch.JSch
import com.jcraft.jsch.JSchException
import com.jcraft.jsch.JSchHostKeyException
import com.jcraft.jsch.JSchUnknownHostKeyException
import com.jcraft.jsch.Session
import com.jcraft.jsch.UIKeyboardInteractive
import com.jcraft.jsch.UserInfo
import java.io.IOException
import java.util.Base64

/** A failure worth showing to the user, in words. */
class ProbeException(message: String, cause: Throwable? = null) : Exception(message, cause)

/**
 * Keeps one SSH connection open and reads the GPU over it. Not thread safe.
 *
 * The server's key is trusted on the first connection and handed to
 * [onHostKey] to be stored; a different key later is refused before the
 * password is sent.
 */
class SshProbe(
    private val config: MonitorConfig,
    private val onHostKey: (String) -> Unit,
) {
    private var session: Session? = null
    private var pinnedKey: String? = config.hostKey

    fun read(): GpuReading {
        val output = try {
            run(GpuProbe.command(config.useSudo))
        } catch (e: Exception) {
            close()
            throw ProbeException(describe(e), e)
        }

        return GpuProbe.parse(output)
    }

    fun close() {
        session?.disconnect()
        session = null
    }

    private fun run(command: String): String {
        val channel = connected().openChannel("exec") as ChannelExec

        return try {
            channel.setCommand(command)
            channel.inputStream = null
            val output = channel.inputStream
            channel.connect(TIMEOUT_MS)
            output.readBytes().toString(Charsets.UTF_8).ifBlank { throw IOException("The host sent no data") }
        } finally {
            channel.disconnect()
        }
    }

    private fun connected(): Session {
        session?.takeIf { it.isConnected }?.let { return it }

        val jsch = JSch().apply { hostKeyRepository = PinnedHostKey() }

        return jsch.getSession(config.user, config.host, config.port).apply {
            setPassword(config.password)
            userInfo = PasswordPrompt(config.password)
            setConfig("StrictHostKeyChecking", "yes")
            setConfig("PreferredAuthentications", "password,keyboard-interactive")
            // A dead link is noticed after two unanswered keep-alives.
            serverAliveInterval = KEEP_ALIVE_MS
            serverAliveCountMax = 1
            connect(TIMEOUT_MS)
            session = this
        }
    }

    private fun describe(e: Exception): String = when {
        e is JSchUnknownHostKeyException || e is JSchHostKeyException ->
            "The PC's SSH key changed. Turn the notification off and on to trust it."
        e is JSchException && e.message.orEmpty().startsWith("Auth") -> "Wrong user name or password"
        else -> "Cannot reach ${config.name}"
    }

    private inner class PinnedHostKey : HostKeyRepository {
        override fun check(host: String, key: ByteArray): Int {
            val offered = Base64.getEncoder().encodeToString(key)

            if (pinnedKey == null) {
                pinnedKey = offered
                onHostKey(offered)
            }

            return if (pinnedKey == offered) HostKeyRepository.OK else HostKeyRepository.CHANGED
        }

        override fun add(hostkey: HostKey, ui: UserInfo?) = Unit
        override fun remove(host: String, type: String?) = Unit
        override fun remove(host: String, type: String?, key: ByteArray?) = Unit
        override fun getKnownHostsRepositoryID(): String = "gpu-monitor"
        override fun getHostKey(): Array<HostKey> = emptyArray()
        override fun getHostKey(host: String?, type: String?): Array<HostKey> = emptyArray()
    }

    /** Answers servers that ask for the password interactively. */
    private class PasswordPrompt(private val password: String) : UserInfo, UIKeyboardInteractive {
        override fun promptKeyboardInteractive(
            destination: String?,
            name: String?,
            instruction: String?,
            prompt: Array<String>,
            echo: BooleanArray?,
        ): Array<String> = Array(prompt.size) { password }

        override fun getPassphrase(): String? = null
        override fun getPassword(): String = password
        override fun promptPassword(message: String?): Boolean = true
        override fun promptPassphrase(message: String?): Boolean = false
        override fun promptYesNo(message: String?): Boolean = false
        override fun showMessage(message: String?) = Unit
    }

    private companion object {
        const val TIMEOUT_MS = 8_000
        const val KEEP_ALIVE_MS = 6_000
    }
}
