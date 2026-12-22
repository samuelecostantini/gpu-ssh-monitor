<?php

namespace App\Parsers;

use App\Data\Disk;
use App\Data\SystemStats;
use App\Ssh\Commands\SystemStatsCommand;

/**
 * Parses the pipe-delimited output of {@see SystemStatsCommand}
 * into a {@see SystemStats}.
 *
 * Recognised lines:
 *   CPU|<cores>|<load1>|<load5>|<load15>|<usagePercent>
 *   RAM|<totalKB>|<availKB>|<swapTotalKB>|<swapFreeKB>
 *   TEMP|<chip>|<label>|<millidegrees>
 *   FAN|<chip>|<label>|<rpm>
 *   DISK|<name>|<sizeBytes>|<model>|<rotational>
 *   MOUNT|<device>|<mountpoint>|<totalBytes>|<usedBytes>
 */
class SystemStatsParser
{
    public function parse(string $output): SystemStats
    {
        $cores = 0;
        $load1 = 0.0;
        $load5 = 0.0;
        $load15 = 0.0;
        $cpuUsagePercent = 0.0;
        $totalRamBytes = 0;
        $availableRamBytes = 0;
        $totalSwapBytes = 0;
        $freeSwapBytes = 0;
        $temperatures = [];
        $fans = [];
        $diskRows = [];
        $mountRows = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $parts = explode('|', $line);
            $kind = array_shift($parts);

            match ($kind) {
                'CPU' => [$cores, $load1, $load5, $load15, $cpuUsagePercent] = [
                    (int) ($parts[0] ?? 0),
                    (float) ($parts[1] ?? 0.0),
                    (float) ($parts[2] ?? 0.0),
                    (float) ($parts[3] ?? 0.0),
                    (float) ($parts[4] ?? 0.0),
                ],
                'RAM' => [$totalRamBytes, $availableRamBytes, $totalSwapBytes, $freeSwapBytes] = [
                    (int) ($parts[0] ?? 0) * 1024,
                    (int) ($parts[1] ?? 0) * 1024,
                    (int) ($parts[2] ?? 0) * 1024,
                    (int) ($parts[3] ?? 0) * 1024,
                ],
                'TEMP' => $temperatures[] = [
                    'chip' => $parts[0] ?? '',
                    'label' => $parts[1] ?? '',
                    'tempC' => round(((float) ($parts[2] ?? 0)) / 1000, 1),
                ],
                'FAN' => $fans[] = [
                    'chip' => $parts[0] ?? '',
                    'label' => $parts[1] ?? '',
                    'rpm' => (int) ($parts[2] ?? 0),
                ],
                'DISK' => $diskRows[] = [
                    'device' => $parts[0] ?? '',
                    'sizeBytes' => (int) ($parts[1] ?? 0),
                    'model' => ($parts[2] ?? '') !== '' ? $parts[2] : null,
                    'isSsd' => ($parts[3] ?? '1') === '0' ? false : true,
                ],
                'MOUNT' => $mountRows[] = $parts,
                default => null,
            };
        }

        return new SystemStats(
            cores: $cores,
            load1: $load1,
            load5: $load5,
            load15: $load15,
            cpuUsagePercent: $cpuUsagePercent,
            totalRamBytes: $totalRamBytes,
            availableRamBytes: $availableRamBytes,
            totalSwapBytes: $totalSwapBytes,
            freeSwapBytes: $freeSwapBytes,
            temperatures: $temperatures,
            fans: $fans,
            disks: $this->buildDisks($diskRows, $mountRows),
        );
    }

    /**
     * Group mount rows under the disk owning each partition device.
     *
     * @param  list<array{device: string, sizeBytes: int, model: ?string, isSsd: bool}>  $diskRows
     * @param  list<list<string>>  $mountRows
     * @return list<Disk>
     */
    private function buildDisks(array $diskRows, array $mountRows): array
    {
        $mountsByDevice = [];

        foreach ($mountRows as $parts) {
            $device = $parts[0] ?? '';

            if ($device === '') {
                continue;
            }

            $mount = [
                'device' => $device,
                'mount' => $parts[1] ?? '',
                'totalBytes' => (int) ($parts[2] ?? 0),
                'usedBytes' => (int) ($parts[3] ?? 0),
            ];

            // Attach to the partition's parent disk; a whole-disk device
            // (no partition suffix) matches its own entry.
            $parent = $this->parentDevice($device);
            $mountsByDevice[$parent][] = $mount;

            if ($parent !== $device) {
                $mountsByDevice[$device][] = $mount;
            }
        }

        return array_map(
            static fn (array $row): Disk => new Disk(
                device: $row['device'],
                model: $row['model'],
                sizeBytes: $row['sizeBytes'],
                isSsd: $row['isSsd'],
                mounts: $mountsByDevice[$row['device']] ?? [],
            ),
            $diskRows,
        );
    }

    /**
     * Map a partition device to its parent disk: sda1 → sda,
     * nvme0n1p1 → nvme0n1, mmcblk0p2 → mmcblk0.
     */
    private function parentDevice(string $device): string
    {
        return (string) preg_replace('/p?\d+$/', '', $device);
    }
}
