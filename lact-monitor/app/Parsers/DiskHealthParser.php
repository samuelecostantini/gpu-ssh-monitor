<?php

namespace App\Parsers;

use App\Data\DiskHealth;
use App\Ssh\Commands\DiskHealthCommand;

/**
 * Parses the pipe-delimited output of {@see DiskHealthCommand}
 * into a list of {@see DiskHealth} reports.
 *
 * Recognised lines:
 *   NO_SMARTCTL|1                              (smartctl not installed)
 *   HEALTH|<device>|<available>|<passed>|<tempC>|<powerOnHours>
 */
class DiskHealthParser
{
    /**
     * @return list<DiskHealth>
     */
    public function parse(string $output): array
    {
        $reports = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $parts = explode('|', $line);

            if (($parts[0] ?? '') === 'NO_SMARTCTL') {
                continue;
            }

            if (($parts[0] ?? '') !== 'HEALTH') {
                continue;
            }

            $reports[] = new DiskHealth(
                device: $parts[1] ?? '',
                available: ($parts[2] ?? '0') === '1',
                passed: ($parts[3] ?? '') === '1' ? true : null,
                temperatureC: $this->saneTemperature($parts[4] ?? ''),
                powerOnHours: $this->sanePowerOnHours($parts[5] ?? ''),
            );
        }

        return $reports;
    }

    /**
     * SMART temperature readings are noisy; keep only plausible values.
     */
    private function saneTemperature(string $raw): ?int
    {
        if ($raw === '' || ! ctype_digit($raw)) {
            return null;
        }

        $temp = (int) $raw;

        return $temp >= 0 && $temp <= 120 ? $temp : null;
    }

    private function sanePowerOnHours(string $raw): ?int
    {
        if ($raw === '' || ! ctype_digit($raw)) {
            return null;
        }

        return (int) $raw;
    }
}
