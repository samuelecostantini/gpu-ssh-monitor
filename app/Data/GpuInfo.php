<?php

namespace App\Data;

/**
 * Parsed `lact cli info` output: an ordered map of "Key: Value"
 * attributes plus the GPU id from the header line, if present.
 */
class GpuInfo
{
    /**
     * @param  array<string, string>  $attributes
     */
    public function __construct(
        public readonly array $attributes,
        public readonly ?string $gpuId = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->attributes === [];
    }

    /**
     * @return array{attributes: array<string, string>, gpuId: string|null}
     */
    public function toArray(): array
    {
        return [
            'attributes' => $this->attributes,
            'gpuId' => $this->gpuId,
        ];
    }

    /**
     * @param  array{attributes: array<string, string>, gpuId?: string|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            attributes: $data['attributes'],
            gpuId: $data['gpuId'] ?? null,
        );
    }
}
