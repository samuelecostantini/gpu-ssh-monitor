<?php

namespace App\Data;

/**
 * One physical disk reported by the host, with its capacity, media
 * type (SSD vs HDD) and the filesystems mounted on its partitions.
 */
class Disk
{
    /**
     * @param  list<array{device: string, mount: string, totalBytes: int, usedBytes: int}>  $mounts
     */
    public function __construct(
        public readonly string $device,
        public readonly ?string $model = null,
        public readonly ?int $sizeBytes = null,
        public readonly ?bool $isSsd = null,
        public readonly array $mounts = [],
    ) {}

    /**
     * Human-readable media type for the UI.
     */
    public function typeLabel(): string
    {
        return match ($this->isSsd) {
            true => 'SSD',
            false => 'HDD',
            null => 'Disk',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'device' => $this->device,
            'model' => $this->model,
            'sizeBytes' => $this->sizeBytes,
            'isSsd' => $this->isSsd,
            'mounts' => $this->mounts,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            device: $data['device'] ?? '',
            model: $data['model'] ?? null,
            sizeBytes: $data['sizeBytes'] ?? null,
            isSsd: $data['isSsd'] ?? null,
            mounts: $data['mounts'] ?? [],
        );
    }
}
