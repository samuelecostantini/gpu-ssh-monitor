<?php

namespace App\Data;

/**
 * The SMART health report for one disk, as read by smartctl.
 * `available` is false when smartctl does not support the device.
 */
class DiskHealth
{
    public function __construct(
        public readonly string $device,
        public readonly bool $available = false,
        public readonly ?bool $passed = null,
        public readonly ?int $temperatureC = null,
        public readonly ?int $powerOnHours = null,
    ) {}

    /**
     * Whether the SMART overall-health self-assessment failed.
     */
    public function isFailed(): bool
    {
        return $this->passed === false;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'device' => $this->device,
            'available' => $this->available,
            'passed' => $this->passed,
            'temperatureC' => $this->temperatureC,
            'powerOnHours' => $this->powerOnHours,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            device: $data['device'] ?? '',
            available: $data['available'] ?? false,
            passed: $data['passed'] ?? null,
            temperatureC: $data['temperatureC'] ?? null,
            powerOnHours: $data['powerOnHours'] ?? null,
        );
    }
}
