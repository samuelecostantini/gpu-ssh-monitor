<?php

namespace App\Data;

/**
 * One poll of the lab machine's system stats: CPU usage, load average,
 * memory and temperature sensor readings. Every field is optional — the
 * host may lack sensors, swap, or per-core /proc/stat lines.
 */
class SystemStats
{
    /**
     * @param  array<int, float>  $perCoreUsage  core index => usage percent
     * @param  list<float>|null  $loadAvg  1/5/15 minute load averages
     * @param  array<string, float>  $temps  sensor label => degrees Celsius
     */
    public function __construct(
        public readonly ?float $cpuUsagePercent = null,
        public readonly array $perCoreUsage = [],
        public readonly ?array $loadAvg = null,
        public readonly ?int $memTotalBytes = null,
        public readonly ?int $memUsedBytes = null,
        public readonly ?int $memAvailableBytes = null,
        public readonly ?int $swapTotalBytes = null,
        public readonly ?int $swapUsedBytes = null,
        public readonly array $temps = [],
    ) {}

    /**
     * @return array{cpuUsagePercent: float|null, perCoreUsage: array<int, float>, loadAvg: list<float>|null, memTotalBytes: int|null, memUsedBytes: int|null, memAvailableBytes: int|null, swapTotalBytes: int|null, swapUsedBytes: int|null, temps: array<string, float>}
     */
    public function toArray(): array
    {
        return [
            'cpuUsagePercent' => $this->cpuUsagePercent,
            'perCoreUsage' => $this->perCoreUsage,
            'loadAvg' => $this->loadAvg,
            'memTotalBytes' => $this->memTotalBytes,
            'memUsedBytes' => $this->memUsedBytes,
            'memAvailableBytes' => $this->memAvailableBytes,
            'swapTotalBytes' => $this->swapTotalBytes,
            'swapUsedBytes' => $this->swapUsedBytes,
            'temps' => $this->temps,
        ];
    }

    /**
     * @param  array{cpuUsagePercent?: float|null, perCoreUsage?: array<int, float>, loadAvg?: list<float>|null, memTotalBytes?: int|null, memUsedBytes?: int|null, memAvailableBytes?: int|null, swapTotalBytes?: int|null, swapUsedBytes?: int|null, temps?: array<string, float>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            cpuUsagePercent: isset($data['cpuUsagePercent']) ? (float) $data['cpuUsagePercent'] : null,
            perCoreUsage: isset($data['perCoreUsage']) && is_array($data['perCoreUsage'])
                ? array_map(static fn ($v) => (float) $v, $data['perCoreUsage'])
                : [],
            loadAvg: isset($data['loadAvg']) && is_array($data['loadAvg'])
                ? array_map(static fn ($v) => (float) $v, $data['loadAvg'])
                : null,
            memTotalBytes: isset($data['memTotalBytes']) ? (int) $data['memTotalBytes'] : null,
            memUsedBytes: isset($data['memUsedBytes']) ? (int) $data['memUsedBytes'] : null,
            memAvailableBytes: isset($data['memAvailableBytes']) ? (int) $data['memAvailableBytes'] : null,
            swapTotalBytes: isset($data['swapTotalBytes']) ? (int) $data['swapTotalBytes'] : null,
            swapUsedBytes: isset($data['swapUsedBytes']) ? (int) $data['swapUsedBytes'] : null,
            temps: isset($data['temps']) && is_array($data['temps'])
                ? array_map(static fn ($v) => (float) $v, $data['temps'])
                : [],
        );
    }

    /**
     * The share of memory in use, 0.0–1.0, or null when unknown.
     */
    public function memoryRatio(): ?float
    {
        if ($this->memTotalBytes === null || $this->memTotalBytes <= 0 || $this->memUsedBytes === null) {
            return null;
        }

        return min(1.0, $this->memUsedBytes / $this->memTotalBytes);
    }
}
