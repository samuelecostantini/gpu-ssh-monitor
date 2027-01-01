<?php

namespace App\Data;

/**
 * Turns readings into the short strings and colours the screens show.
 */
final class Format
{
    public const WARNING = '#F59E0B';

    public const CRITICAL = '#EF4444';

    /**
     * "13.7 GiB"; empty for an unknown value.
     */
    public static function bytes(int|float|null $bytes): string
    {
        if ($bytes === null) {
            return '';
        }

        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $value = (float) $bytes;
        $unit = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return self::number($value, $unit === 0 || $value >= 100 ? 0 : 1).' '.$units[$unit];
    }

    /**
     * "13.7 / 24 GiB" for a pair of MiB readings.
     */
    public static function vram(?int $usedMiB, ?int $totalMiB): string
    {
        if ($usedMiB === null || $totalMiB === null) {
            return '—';
        }

        return $totalMiB < 1024
            ? $usedMiB.' / '.$totalMiB.' MiB'
            : self::number($usedMiB / 1024, 1).' / '.self::number($totalMiB / 1024, 0).' GiB';
    }

    /**
     * A number without a pointless ".0".
     */
    public static function number(float $value, int $decimals = 1): string
    {
        $formatted = number_format($value, $decimals, '.', '');

        return $decimals > 0 ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }

    /**
     * "3.2K", "1.4M": token counts.
     */
    public static function count(int $value): string
    {
        return match (true) {
            $value >= 1_000_000 => self::number($value / 1_000_000).'M',
            $value >= 1_000 => self::number($value / 1_000).'K',
            default => (string) $value,
        };
    }

    /**
     * "2d 4h", "3h 12m", "5m", "40s".
     */
    public static function duration(?int $seconds): string
    {
        return match (true) {
            $seconds === null => '—',
            $seconds >= 86400 => intdiv($seconds, 86400).'d '.intdiv($seconds % 86400, 3600).'h',
            $seconds >= 3600 => intdiv($seconds, 3600).'h '.intdiv($seconds % 3600, 60).'m',
            $seconds >= 60 => intdiv($seconds, 60).'m',
            default => $seconds.'s',
        };
    }

    /**
     * Fill for a meter: null is the theme's primary colour.
     */
    public static function meterColor(?float $ratio): ?string
    {
        return match (true) {
            $ratio === null => null,
            $ratio >= 0.95 => self::CRITICAL,
            $ratio >= 0.85 => self::WARNING,
            default => null,
        };
    }

    /**
     * Text class for a temperature: calm until it nears the limit.
     */
    public static function heatClass(?float $celsius, float $warning = 90, float $critical = 105): string
    {
        return match (true) {
            $celsius === null => 'text-theme-on-surface',
            $celsius >= $critical => 'text-theme-destructive',
            $celsius >= $warning => 'text-theme-warning',
            default => 'text-theme-on-surface',
        };
    }
}
