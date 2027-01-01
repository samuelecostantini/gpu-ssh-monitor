<?php

namespace App\Parsers;

use App\Data\GpuStats;

/**
 * Parses `lact cli stats` output into a {@see GpuStats}.
 *
 * Recognised lines (lact only prints what the driver reports):
 *   GPU Clockspeed: 2520 MHz
 *   VRAM Clockspeed: 10500 MHz
 *   GPU Voltage: 1100 mV
 *   Power Usage: 85.3/320 W
 *   Power Sensor 12V-High: 12.3 W
 *   Temperatures: edge: 55°C, junction: 65°C
 *   VRAM Usage: 2048/16384 MiB
 *   Throttling: No
 *   Fan Speed: 45% (1200 RPM)
 *   Fan Control Mode: Automatic
 */
class GpuStatsParser
{
    public function parse(string $output): GpuStats
    {
        $gpuClockMhz = null;
        $vramClockMhz = null;
        $gpuVoltageMv = null;
        $powerUsageW = null;
        $powerCapW = null;
        $powerSensors = [];
        $temperatures = [];
        $vramUsedMiB = null;
        $vramTotalMiB = null;
        $throttling = null;
        $fanSpeedPercent = null;
        $fanSpeedRpm = null;
        $fanControlMode = null;
        $busyPercent = null;
        $sysfsPower = null;

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '=')) {
                continue;
            }

            if (preg_match('/^GPU Clockspeed:\s*([\d.]+)\s*MHz$/u', $line, $m)) {
                $gpuClockMhz = (int) $m[1];
            } elseif (preg_match('/^VRAM Clockspeed:\s*([\d.]+)\s*MHz$/u', $line, $m)) {
                $vramClockMhz = (int) $m[1];
            } elseif (preg_match('/^GPU Voltage:\s*([\d.]+)\s*mV$/u', $line, $m)) {
                $gpuVoltageMv = (int) $m[1];
            } elseif (preg_match('/^Power Usage:\s*([\d.]+)\s*\/\s*([\d.]+)\s*W$/u', $line, $m)) {
                $powerUsageW = (float) $m[1];
                $powerCapW = (float) $m[2];
            } elseif (preg_match('/^Power Sensor\s*(.+?):\s*([\d.]+)\s*W$/u', $line, $m)) {
                $powerSensors[trim($m[1])] = (float) $m[2];
            } elseif (preg_match('/^Temperatures:\s*(.+)$/u', $line, $m)) {
                foreach (explode(',', $m[1]) as $sensor) {
                    if (preg_match('/^\s*(.+?):\s*([\d.]+)\s*°C\s*$/u', $sensor, $t)) {
                        $temperatures[trim($t[1])] = (int) $t[2];
                    }
                }
            } elseif (preg_match('/^VRAM Usage:\s*(\d+)\s*\/\s*(\d+)\s*MiB$/u', $line, $m)) {
                $vramUsedMiB = (int) $m[1];
                $vramTotalMiB = (int) $m[2];
            } elseif (preg_match('/^Throttling:\s*(.+)$/u', $line, $m)) {
                $throttling = trim($m[1]);
            } elseif (preg_match('/^Fan Speed:\s*([\d.]+)%\s*(?:\((\d+)\s*RPM\))?$/u', $line, $m)) {
                $fanSpeedPercent = (float) $m[1];
                $fanSpeedRpm = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : null;
            } elseif (preg_match('/^Fan Control Mode:\s*(.+)$/u', $line, $m)) {
                $fanControlMode = trim($m[1]);
            } elseif (preg_match('/^Sysfs Busy:\s*(\d+)$/', $line, $m)) {
                $busyPercent = (int) $m[1];
            } elseif (preg_match('/^Sysfs Power:\s*(\d+)\s*\/\s*(\d*)$/', $line, $m)) {
                // Microwatts; the cap is empty on cards without one.
                $sysfsPower = [(int) $m[1] / 1_000_000, $m[2] !== '' ? (int) $m[2] / 1_000_000 : null];
            }
        }

        if ($powerUsageW === null && $sysfsPower !== null) {
            [$powerUsageW, $powerCapW] = $sysfsPower;
        }

        return new GpuStats(
            gpuClockMhz: $gpuClockMhz,
            vramClockMhz: $vramClockMhz,
            gpuVoltageMv: $gpuVoltageMv,
            powerUsageW: $powerUsageW,
            powerCapW: $powerCapW,
            powerSensors: $powerSensors,
            temperatures: $temperatures,
            vramUsedMiB: $vramUsedMiB,
            vramTotalMiB: $vramTotalMiB,
            throttling: $throttling,
            fanSpeedPercent: $fanSpeedPercent,
            fanSpeedRpm: $fanSpeedRpm,
            fanControlMode: $fanControlMode,
            busyPercent: $busyPercent,
        );
    }
}
