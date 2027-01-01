package com.nativephp.mobile.gpumonitor

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class GpuReadingTest {
    /** Trimmed from a real host: RX 7900 XTX, `lact` without a power line. */
    private fun output(active: Int = 0, slot: String = """{"state": "idle", "tok_s": null}""") = """

__HLC_SECTION name
1: 1002:744C-1DA2:E471-0000:03:00.0 (AMD Radeon RX 7900 XTX) [Dedicated]

__HLC_SECTION gpu
GPU 1002:744C-1DA2:E471-0000:03:00.0:
GPU Clockspeed: 27 MHz
Temperatures: vrsoc: 42°C, edge: 38°C, mem: 62°C, junction: 48°C
VRAM Usage: 13983/24560 MiB
Throttling: No
Fan Speed: 15% (543 RPM)

Sysfs Busy: 97
Sysfs Power: 64000000 / 402000000

__HLC_SECTION load
0.94 0.92 0.95 1/2 3

__HLC_SECTION mem
               total        used        free
Mem:     32720891904 12101709824  1234567890
Swap:    18021715968   157286400 17864429568

__HLC_SECTION strata
{"ok": true, "snapshot": {"model": {"id": "inkling", "loaded": true}, "work": {"active": $active, "slots": [$slot, {"state": "idle"}]}, "rates": {"answer_tok_s": null}, "recent": [{"output_tokens": 308, "decode_ms": 4000}]}}
"""

    @Test
    fun readsTheHeadlineFigures() {
        val reading = GpuProbe.parse(output())

        assertEquals("62° · 13.7/24 GiB · 64 W", reading.headline())
        assertEquals("inkling · idle", reading.modelLine())
        assertEquals("junction 48° · mem 62° · edge 38°", reading.temperatureLine())
        assertEquals("0 of 2 slots busy · last answer 77 tok/s", reading.strataLine())
        assertEquals("fan 15% · CPU load 0.9 · RAM 11.3/30 GiB", reading.detailLine())
        assertEquals(402, reading.powerCapW)
        assertEquals(97, reading.busyPercent)
        assertFalse(reading.throttling)
    }

    @Test
    fun showsTheLiveSpeedWhileAnswering() {
        val reading = GpuProbe.parse(output(active = 1, slot = """{"state": "generating", "tok_s": 61.2}"""))

        assertEquals("inkling · 61 tok/s", reading.modelLine())
    }

    @Test
    fun prefersThePowerLineOfLact() {
        val reading = GpuProbe.parse("__HLC_SECTION gpu\nPower Usage: 240.4/402 W\nSysfs Power: 1000000 / \n")

        assertEquals(240, reading.powerW)
    }

    @Test
    fun saysWhenNoModelIsLoaded() {
        val reading = GpuProbe.parse("__HLC_SECTION strata\n{\"ok\": false, \"error\": {\"code\": 3}}\n")

        assertTrue(reading.strataInstalled)
        assertNull(reading.model)
        assertEquals("No model loaded", reading.modelLine())
        assertEquals("No GPU readings", reading.headline())
    }

    @Test
    fun namesTheGpuWithoutStrata() {
        val reading = GpuProbe.parse("__HLC_SECTION name\n0: 10DE:2704-1462:5110-0000:09:00.0 (GeForce RTX 4080) [Dedicated]\n")

        assertEquals("GeForce RTX 4080", reading.modelLine())
    }

    @Test
    fun quotesTheScriptForTheRemoteShell() {
        val command = GpuProbe.command(useSudo = true)

        assertTrue(command.startsWith("sh -c 'LACT=\"sudo -n lact\"\n"))
        assertTrue(command.endsWith("true'"))
        assertTrue("printf '\\''\\n__HLC_SECTION %s\\n'\\''" in command)
    }
}
