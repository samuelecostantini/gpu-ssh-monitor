<?php

namespace App\Data;

/**
 * Parsed `lact cli stats` output. Every field is optional: lact only
 * prints the lines the GPU's driver actually reports.
 */
class GpuStats
{
    /**
     * @param  array<string, float>  $powerSensors  label => watts
     * @param  array<string, int>  $temperatures  sensor name => degrees Celsius
     */
    public function __construct(
        public readonly ?int $gpuClockMhz = null,
        public readonly ?int $vramClockMhz = null,
        public readonly ?int $gpuVoltageMv = null,
        public readonly ?float $powerUsageW = null,
        public readonly ?float $powerCapW = null,
        public readonly array $powerSensors = [],
        public readonly array $temperatures = [],
        public readonly ?int $vramUsedMiB = null,
        public readonly ?int $vramTotalMiB = null,
        public readonly ?string $throttling = null,
        public readonly ?float $fanSpeedPercent = null,
        public readonly ?int $fanSpeedRpm = null,
        public readonly ?string $fanControlMode = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->toArray() === (new self)->toArray();
    }

    /**
     * Whether the GPU reports any kind of throttling.
     */
    public function isThrottled(): bool
    {
        return $this->throttling !== null && $this->throttling !== 'No';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'gpuClockMhz' => $this->gpuClockMhz,
            'vramClockMhz' => $this->vramClockMhz,
            'gpuVoltageMv' => $this->gpuVoltageMv,
            'powerUsageW' => $this->powerUsageW,
            'powerCapW' => $this->powerCapW,
            'powerSensors' => $this->powerSensors,
            'temperatures' => $this->temperatures,
            'vramUsedMiB' => $this->vramUsedMiB,
            'vramTotalMiB' => $this->vramTotalMiB,
            'throttling' => $this->throttling,
            'fanSpeedPercent' => $this->fanSpeedPercent,
            'fanSpeedRpm' => $this->fanSpeedRpm,
            'fanControlMode' => $this->fanControlMode,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            gpuClockMhz: $data['gpuClockMhz'] ?? null,
            vramClockMhz: $data['vramClockMhz'] ?? null,
            gpuVoltageMv: $data['gpuVoltageMv'] ?? null,
            powerUsageW: $data['powerUsageW'] ?? null,
            powerCapW: $data['powerCapW'] ?? null,
            powerSensors: $data['powerSensors'] ?? [],
            temperatures: $data['temperatures'] ?? [],
            vramUsedMiB: $data['vramUsedMiB'] ?? null,
            vramTotalMiB: $data['vramTotalMiB'] ?? null,
            throttling: $data['throttling'] ?? null,
            fanSpeedPercent: $data['fanSpeedPercent'] ?? null,
            fanSpeedRpm: $data['fanSpeedRpm'] ?? null,
            fanControlMode: $data['fanControlMode'] ?? null,
        );
    }
}
