<?php

namespace App\Parsers;

use App\Data\SystemStats;
use App\Ssh\Commands\LabSnapshotCommand;

/**
 * Parses the sectioned output of {@see LabSnapshotCommand}
 * into a {@see SystemStats}.
 *
 * The command emits one `__HLC_SECTION <name>` marker line before each
 * block:
 *   cpu1 / cpu2 — two `/proc/stat` samples a second apart (plus nothing else)
 *   load        — the `/proc/loadavg` line
 *   mem         — `free -b` output
 *   temps       — `sensors -j` JSON, or `<type> <millidegrees>` lines from
 *                 /sys/class/thermal when lm-sensors is not installed
 */
class SystemStatsParser
{
    public function parse(string $output): SystemStats
    {
        $sections = SectionParser::split($output);

        $cpu = $this->parseCpu($sections['cpu1'] ?? '', $sections['cpu2'] ?? '');
        $load = $this->parseLoadAvg($sections['load'] ?? '');
        $mem = $this->parseMem($sections['mem'] ?? '');
        $temps = $this->parseTemps($sections['temps'] ?? '');

        return new SystemStats(
            cpuUsagePercent: $cpu['usage'],
            perCoreUsage: $cpu['perCore'],
            loadAvg: $load,
            memTotalBytes: $mem['total'],
            memUsedBytes: $mem['used'],
            memAvailableBytes: $mem['available'],
            swapTotalBytes: $mem['swapTotal'],
            swapUsedBytes: $mem['swapUsed'],
            temps: $temps,
        );
    }

    /**
     * CPU usage from two /proc/stat samples: the delta of idle+iowait over
     * the delta of all fields, per row. The aggregate `cpu` row is the
     * headline number; `cpuN` rows become the per-core map.
     *
     * @return array{usage: float|null, perCore: array<int, float>}
     */
    private function parseCpu(string $sample1, string $sample2): array
    {
        $first = $this->parseStatRows($sample1);
        $second = $this->parseStatRows($sample2);

        $usage = null;
        $perCore = [];

        foreach ($first as $name => $row1) {
            if (! isset($second[$name])) {
                continue;
            }

            $row2 = $second[$name];
            $totalDelta = array_sum($row2) - array_sum($row1);

            if ($totalDelta <= 0) {
                continue;
            }

            // Fields: user nice system idle iowait irq softirq steal guest guest_nice
            $idleDelta = ($row2[3] + ($row2[4] ?? 0)) - ($row1[3] + ($row1[4] ?? 0));
            $percent = round((1 - $idleDelta / $totalDelta) * 100, 1);
            $percent = max(0.0, min(100.0, $percent));

            if ($name === 'cpu') {
                $usage = $percent;
            } elseif (preg_match('/^cpu(\d+)$/', $name, $m) === 1) {
                $perCore[(int) $m[1]] = $percent;
            }
        }

        return ['usage' => $usage, 'perCore' => $perCore];
    }

    /**
     * @return array<string, list<int>> row name ("cpu", "cpu0", …) => numeric fields
     */
    private function parseStatRows(string $sample): array
    {
        $rows = [];

        foreach (preg_split('/\R/', $sample) ?: [] as $line) {
            $parts = preg_split('/\s+/', trim($line)) ?: [];

            if (count($parts) < 5 || ! preg_match('/^cpu\d*$/', $parts[0])) {
                continue;
            }

            $rows[$parts[0]] = array_map('intval', array_slice($parts, 1));
        }

        return $rows;
    }

    /**
     * @return list<float>|null
     */
    private function parseLoadAvg(string $section): ?array
    {
        foreach (preg_split('/\R/', $section) ?: [] as $line) {
            if (preg_match('/^(\d+\.\d+)\s+(\d+\.\d+)\s+(\d+\.\d+)/', trim($line), $m) === 1) {
                return [(float) $m[1], (float) $m[2], (float) $m[3]];
            }
        }

        return null;
    }

    /**
     * `free -b` output: "Mem:" and "Swap:" rows of byte counts.
     * Columns: total used free shared buff/cache available.
     *
     * @return array{total: int|null, used: int|null, available: int|null, swapTotal: int|null, swapUsed: int|null}
     */
    private function parseMem(string $section): array
    {
        $result = ['total' => null, 'used' => null, 'available' => null, 'swapTotal' => null, 'swapUsed' => null];

        foreach (preg_split('/\R/', $section) ?: [] as $line) {
            $parts = preg_split('/\s+/', trim($line)) ?: [];

            if (($parts[0] ?? '') === 'Mem:' && count($parts) >= 7) {
                $result['total'] = (int) $parts[1];
                $result['used'] = (int) $parts[2];
                $result['available'] = (int) $parts[6];
            } elseif (($parts[0] ?? '') === 'Swap:' && count($parts) >= 3) {
                $result['swapTotal'] = (int) $parts[1];
                $result['swapUsed'] = (int) $parts[2];
            }
        }

        return $result;
    }

    /**
     * Temperature sensors: `sensors -j` JSON when available, otherwise
     * `<type> <millidegrees>` lines from /sys/class/thermal.
     *
     * @return array<string, float>
     */
    private function parseTemps(string $section): array
    {
        $trimmed = trim($section);

        if ($trimmed !== '' && $trimmed[0] === '{') {
            return $this->parseSensorsJson($trimmed);
        }

        return $this->parseThermalZones($section);
    }

    /**
     * `sensors -j` nests the readings as chip => feature => {tempN_input}.
     * GPU chips are left out: the GPU cards already show those sensors.
     *
     * @return array<string, float>
     */
    private function parseSensorsJson(string $json): array
    {
        $decoded = json_decode($json, true);

        if (! is_array($decoded)) {
            return [];
        }

        $temps = [];
        $chipCounts = [];

        foreach ($decoded as $chip => $features) {
            $driver = explode('-', (string) $chip)[0];

            if (! is_array($features) || in_array($driver, ['amdgpu', 'nouveau', 'radeon'], true)) {
                continue;
            }

            $chipLabel = match ($driver) {
                'k10temp', 'coretemp', 'zenpower' => 'CPU',
                'nvme' => 'NVMe',
                'acpitz' => 'ACPI',
                'gigabyte_wmi', 'asus_wmi_sensors', 'nct6775', 'nct6798', 'it8688' => 'Board',
                default => $driver,
            };
            $chipCounts[$chipLabel] = ($chipCounts[$chipLabel] ?? 0) + 1;

            if ($chipCounts[$chipLabel] > 1) {
                $chipLabel .= ' '.$chipCounts[$chipLabel];
            }

            foreach ($features as $feature => $readings) {
                $celsius = is_array($readings) ? $this->temperatureInput($readings) : null;

                if ($celsius === null || ($driver === 'nvme' && $feature !== 'Composite')) {
                    continue;
                }

                $name = match (true) {
                    $feature === 'Composite' => '',
                    preg_match('/^temp(\d+)$/', (string) $feature, $m) === 1 => ' #'.$m[1],
                    default => ' '.$feature,
                };

                $temps[$chipLabel.$name] = round($celsius, 1);
            }
        }

        return $temps;
    }

    /**
     * @param  array<string, mixed>  $readings
     */
    private function temperatureInput(array $readings): ?float
    {
        foreach ($readings as $key => $value) {
            if (is_numeric($value) && $value > 0 && preg_match('/^temp\d+_input$/', (string) $key) === 1) {
                return (float) $value;
            }
        }

        return null;
    }

    /**
     * @return array<string, float>
     */
    private function parseThermalZones(string $section): array
    {
        $temps = [];

        foreach (preg_split('/\R/', $section) ?: [] as $line) {
            if (preg_match('/^(\S+)\s+(\d+)$/', trim($line), $m) === 1) {
                $temps[$m[1]] = round(((int) $m[2]) / 1000, 1);
            }
        }

        return $temps;
    }
}
