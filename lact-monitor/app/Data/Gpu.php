<?php

namespace App\Data;

/**
 * One GPU as reported by `lact cli list-gpus`.
 */
class Gpu
{
    public function __construct(
        public readonly int $index,
        public readonly string $pciId,
        public readonly string $name,
        public readonly ?string $gpuType = null,
    ) {}

    public function isDedicated(): bool
    {
        return $this->gpuType === 'Dedicated';
    }

    /**
     * @return array{index: int, pciId: string, name: string, gpuType: string|null}
     */
    public function toArray(): array
    {
        return [
            'index' => $this->index,
            'pciId' => $this->pciId,
            'name' => $this->name,
            'gpuType' => $this->gpuType,
        ];
    }

    /**
     * @param  array{index: int, pciId: string, name: string, gpuType?: string|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            index: (int) $data['index'],
            pciId: (string) $data['pciId'],
            name: (string) $data['name'],
            gpuType: $data['gpuType'] ?? null,
        );
    }
}
