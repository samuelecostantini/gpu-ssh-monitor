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
        public readonly ?int $busyPercent = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->toArray() === (new self)->toArray();
    }

    /**
     * Whether the GPU reports any kind of throttling.
     */
    /**
     * The hottest sensor, which is the one that throttles the card.
     */
    public function hottest(): ?float
    {
        return $this->temperatures === [] ? null : (float) max($this->temperatures);
    }

    /**
     * The sensors in a fixed order, the telling ones first: `lact` prints
     * them in a different order on every call.
     *
     * @return array<string, int|float>
     */
    public function orderedTemperatures(): array
    {
        $ordered = $this->temperatures;
        $rank = array_flip(['junction', 'mem', 'edge']);

        uksort($ordered, static fn (string $a, string $b): int => [$rank[$a] ?? 9, $a] <=> [$rank[$b] ?? 9, $b]);

        return $ordered;
    }

    public function vramRatio(): ?float
    {
        return $this->vramUsedMiB !== null && $this->vramTotalMiB > 0
            ? min(1.0, $this->vramUsedMiB / $this->vramTotalMiB)
            : null;
    }

    public function powerRatio(): ?float
    {
        return $this->powerUsageW !== null && $this->powerCapW > 0
            ? min(1.0, $this->powerUsageW / $this->powerCapW)
            : null;
    }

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
            'busyPercent' => $this->busyPercent,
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
            busyPercent: $data['busyPercent'] ?? null,
        );
    }
}
