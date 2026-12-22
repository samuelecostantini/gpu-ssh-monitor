<?php

namespace App\Data;

/**
 * A point-in-time snapshot of a host's CPU, memory and disks.
 */
class SystemStats
{
    /**
     * @param  list<array{chip: string, label: string, tempC: float}>  $temperatures
     * @param  list<array{chip: string, label: string, rpm: int}>  $fans
     * @param  list<Disk>  $disks
     */
    public function __construct(
        public readonly int $cores = 0,
        public readonly float $load1 = 0.0,
        public readonly float $load5 = 0.0,
        public readonly float $load15 = 0.0,
        public readonly float $cpuUsagePercent = 0.0,
        public readonly int $totalRamBytes = 0,
        public readonly int $availableRamBytes = 0,
        public readonly int $totalSwapBytes = 0,
        public readonly int $freeSwapBytes = 0,
        public readonly array $temperatures = [],
        public readonly array $fans = [],
        public readonly array $disks = [],
    ) {}

    /**
     * Whether the snapshot carries no usable information.
     */
    public function isEmpty(): bool
    {
        return $this->cores === 0
            && $this->totalRamBytes === 0
            && $this->disks === [];
    }

    /**
     * RAM usage as a 0–1 ratio.
     */
    public function ramUsageRatio(): float
    {
        if ($this->totalRamBytes <= 0) {
            return 0.0;
        }

        $used = $this->totalRamBytes - $this->availableRamBytes;

        return max(0.0, min(1.0, $used / $this->totalRamBytes));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'cores' => $this->cores,
            'load1' => $this->load1,
            'load5' => $this->load5,
            'load15' => $this->load15,
            'cpuUsagePercent' => $this->cpuUsagePercent,
            'totalRamBytes' => $this->totalRamBytes,
            'availableRamBytes' => $this->availableRamBytes,
            'totalSwapBytes' => $this->totalSwapBytes,
            'freeSwapBytes' => $this->freeSwapBytes,
            'temperatures' => $this->temperatures,
            'fans' => $this->fans,
            'disks' => array_map(
                static fn (Disk $disk): array => $disk->toArray(),
                $this->disks,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            cores: (int) ($data['cores'] ?? 0),
            load1: (float) ($data['load1'] ?? 0.0),
            load5: (float) ($data['load5'] ?? 0.0),
            load15: (float) ($data['load15'] ?? 0.0),
            cpuUsagePercent: (float) ($data['cpuUsagePercent'] ?? 0.0),
            totalRamBytes: (int) ($data['totalRamBytes'] ?? 0),
            availableRamBytes: (int) ($data['availableRamBytes'] ?? 0),
            totalSwapBytes: (int) ($data['totalSwapBytes'] ?? 0),
            freeSwapBytes: (int) ($data['freeSwapBytes'] ?? 0),
            temperatures: $data['temperatures'] ?? [],
            fans: $data['fans'] ?? [],
            disks: array_map(
                static fn (array $disk): Disk => Disk::fromArray($disk),
                $data['disks'] ?? [],
            ),
        );
    }
}
