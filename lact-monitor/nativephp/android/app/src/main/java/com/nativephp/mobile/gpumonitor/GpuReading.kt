package com.nativephp.mobile.gpumonitor

import org.json.JSONObject
import java.util.Locale
import kotlin.math.roundToInt

/** One reading of the host, as far as the notification shows it. */
data class GpuReading(
    val gpuName: String? = null,
    /** Sensor name to degrees Celsius. */
    val temperatures: Map<String, Int> = emptyMap(),
    val vramUsedMiB: Int? = null,
    val vramTotalMiB: Int? = null,
    val powerW: Int? = null,
    val powerCapW: Int? = null,
    val busyPercent: Int? = null,
    val fanPercent: Int? = null,
    val throttling: Boolean = false,
    val strataInstalled: Boolean = false,
    /** Model Strata has loaded, null when none is. */
    val model: String? = null,
    val activeRequests: Int = 0,
    val slots: Int = 0,
    val tokensPerSecond: Double? = null,
    val lastTokensPerSecond: Double? = null,
    val cpuLoad: Double? = null,
    val memUsedBytes: Long? = null,
    val memTotalBytes: Long? = null,
) {
    /** The hottest sensor: it is the one that throttles the card. */
    val hottest: Int? get() = temperatures.values.maxOrNull()

    /** "62° · 13.7/24 GiB · 240 W" */
    fun headline(): String = listOfNotNull(
        hottest?.let { "$it°" },
        vram(),
        powerW?.let { "$it W" },
    ).joinToString(" · ").ifEmpty { "No GPU readings" }

    /** What the GPU is working on, with the speed when there is one. */
    fun modelLine(): String = when {
        !strataInstalled -> gpuName ?: ""
        model == null -> "No model loaded"
        activeRequests > 0 -> "$model · " + (tokensPerSecond?.let { "${it.roundToInt()} tok/s" } ?: "working")
        else -> "$model · idle"
    }

    fun vram(): String? {
        val used = vramUsedMiB ?: return null
        val total = vramTotalMiB ?: return null

        return if (total < 1024) "$used/$total MiB" else "${gib(used / 1024.0)}/${(total / 1024.0).roundToInt()} GiB"
    }

    /** "junction 78° · mem 84° · edge 61°" */
    fun temperatureLine(): String = temperatures.entries
        .sortedWith(compareBy({ SENSOR_ORDER.indexOf(it.key).let { i -> if (i < 0) 9 else i } }, { it.key }))
        .take(3)
        .joinToString(" · ") { "${it.key} ${it.value}°" }

    /** Everything that does not get a bar of its own. */
    fun detailLine(): String = listOfNotNull(
        fanPercent?.let { "fan $it%" },
        cpuLoad?.let { "CPU load " + String.format(Locale.US, "%.1f", it) },
        if (memUsedBytes != null && memTotalBytes != null) {
            "RAM ${gib(memUsedBytes / GIB)}/${(memTotalBytes / GIB).roundToInt()} GiB"
        } else {
            null
        },
    ).joinToString(" · ")

    /** "1 of 3 slots busy · last answer 77 tok/s" */
    fun strataLine(): String? {
        if (model == null) return null

        return listOfNotNull(
            if (slots > 0) "$activeRequests of $slots slots busy" else null,
            lastTokensPerSecond?.let { "last answer ${it.roundToInt()} tok/s" },
        ).joinToString(" · ").ifEmpty { null }
    }

    companion object {
        private const val GIB = 1024.0 * 1024 * 1024
        private val SENSOR_ORDER = listOf("junction", "mem", "edge")

        private fun gib(value: Double): String = String.format(Locale.US, "%.1f", value).removeSuffix(".0")
    }
}

/** The script the service runs on the host, and how its output is read. */
object GpuProbe {
    fun command(useSudo: Boolean): String {
        val lact = if (useSudo) "sudo -n lact" else "lact"
        val script = "LACT=\"$lact\"\n$SCRIPT"

        return "sh -c '" + script.replace("'", "'\\''") + "'"
    }

    fun parse(output: String): GpuReading {
        val sections = Regex("^__HLC_SECTION (\\w+)\\r?$", RegexOption.MULTILINE).let { marker ->
            val names = marker.findAll(output).map { it.groupValues[1] }.toList()
            names.zip(marker.split(output).drop(1)).toMap()
        }
        val gpu = sections["gpu"].orEmpty()
        val memory = find(sections["mem"].orEmpty(), "Mem:\\s+(\\d+)\\s+(\\d+)")
        val power = find(gpu, "Power Usage:\\s*([\\d.]+)\\s*/\\s*([\\d.]+)\\s*W")?.map { it.toDouble() }
            ?: find(gpu, "Sysfs Power: (\\d+) / (\\d*)")?.map { (it.toDoubleOrNull() ?: 0.0) / 1_000_000 }

        val reading = GpuReading(
            gpuName = find(sections["name"].orEmpty(), "\\((.+?)\\)(?:\\s*\\[[^]]+])?\\s*$")?.first(),
            temperatures = find(gpu, "Temperatures: (.+)")?.first().orEmpty().split(',')
                .mapNotNull { find(it, "^\\s*(.+?):\\s*(\\d+)") }
                .associate { (sensor, celsius) -> sensor to celsius.toInt() },
            vramUsedMiB = find(gpu, "VRAM Usage: (\\d+)/")?.first()?.toInt(),
            vramTotalMiB = find(gpu, "VRAM Usage: \\d+/(\\d+)")?.first()?.toInt(),
            powerW = power?.get(0)?.roundToInt(),
            powerCapW = power?.get(1)?.roundToInt()?.takeIf { it > 0 },
            busyPercent = find(gpu, "Sysfs Busy: (\\d+)")?.first()?.toInt(),
            fanPercent = find(gpu, "Fan Speed: ([\\d.]+)%")?.first()?.toDouble()?.roundToInt(),
            throttling = find(gpu, "Throttling: (.+)")?.first()?.trim().let { it != null && it != "No" },
            cpuLoad = sections["load"]?.trim()?.substringBefore(' ')?.toDoubleOrNull(),
            memTotalBytes = memory?.get(0)?.toLong(),
            memUsedBytes = memory?.get(1)?.toLong(),
            strataInstalled = "strata" in sections,
        )

        return sections["strata"]?.let { withStrata(reading, it) } ?: reading
    }

    private fun withStrata(reading: GpuReading, output: String): GpuReading {
        val snapshot = try {
            output.lineSequence().firstOrNull { it.startsWith("{") }?.let { JSONObject(it).optJSONObject("snapshot") }
        } catch (e: Exception) {
            null
        } ?: return reading

        val model = snapshot.optJSONObject("model")
        if (model == null || !model.optBoolean("loaded", true)) return reading

        val work = snapshot.optJSONObject("work")
        val slots = work?.optJSONArray("slots")
        val slotSpeed = (0 until (slots?.length() ?: 0))
            .sumOf { slots!!.optJSONObject(it)?.optDouble("tok_s", 0.0)?.takeIf(Double::isFinite) ?: 0.0 }
        val last = snapshot.optJSONArray("recent")?.optJSONObject(0)
        val decodeMs = last?.optDouble("decode_ms", 0.0) ?: 0.0

        return reading.copy(
            model = model.optString("id").ifEmpty { null },
            activeRequests = work?.optInt("active") ?: 0,
            slots = slots?.length() ?: 0,
            tokensPerSecond = snapshot.optJSONObject("rates")?.optDouble("answer_tok_s")?.takeIf { it.isFinite() && it > 0 }
                ?: slotSpeed.takeIf { it > 0 },
            lastTokensPerSecond = if (decodeMs > 0) last!!.optInt("output_tokens") / decodeMs * 1000 else null,
        )
    }

    /** The groups of the first match, or null. */
    private fun find(text: String, pattern: String): List<String>? =
        Regex(pattern, RegexOption.MULTILINE).find(text)?.groupValues?.drop(1)

    /**
     * Watches the first dedicated GPU, else the first one. Wattage and load
     * come from sysfs because `lact` leaves the power line out on some cards.
     */
    private val SCRIPT = """
        PATH="${'$'}HOME/.local/bin:${'$'}PATH"; export PATH
        section() { printf '\n__HLC_SECTION %s\n' "${'$'}1"; }
        gpus=${'$'}(timeout 5 ${'$'}LACT cli list-gpus 2>/dev/null)
        line=${'$'}(printf '%s\n' "${'$'}gpus" | grep '\[Dedicated\]' | head -n 1)
        [ -n "${'$'}line" ] || line=${'$'}(printf '%s\n' "${'$'}gpus" | head -n 1)
        section name
        printf '%s\n' "${'$'}line"
        section gpu
        if [ -n "${'$'}line" ]; then
          timeout 5 ${'$'}LACT cli --gpu-id="${'$'}{line%%:*}" stats 2>/dev/null
          pci=${'$'}(printf '%s\n' "${'$'}line" | sed -n 's/^.*-\([0-9A-Fa-f]*:[0-9A-Fa-f]*:[0-9A-Fa-f]*\.[0-9]*\) .*/\1/p')
          sys="/sys/bus/pci/devices/${'$'}pci"
          if [ -n "${'$'}pci" ] && [ -d "${'$'}sys" ]; then
            printf '\nSysfs Busy: %s\n' "${'$'}(cat "${'$'}sys/gpu_busy_percent" 2>/dev/null)"
            printf 'Sysfs Power: %s / %s\n' \
              "${'$'}(cat "${'$'}sys"/hwmon/hwmon*/power1_average "${'$'}sys"/hwmon/hwmon*/power1_input 2>/dev/null | head -n 1)" \
              "${'$'}(cat "${'$'}sys"/hwmon/hwmon*/power1_cap 2>/dev/null | head -n 1)"
          fi
        fi
        section load
        cat /proc/loadavg
        section mem
        LC_ALL=C free -b
        if command -v strata >/dev/null 2>&1; then
          section strata
          timeout 5 strata status --json 2>/dev/null
        fi
        true
    """.trimIndent()
}
