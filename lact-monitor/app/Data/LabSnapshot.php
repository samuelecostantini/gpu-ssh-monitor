<?php

namespace App\Data;

/**
 * One reading of the whole lab machine, as the dashboard shows it.
 */
class LabSnapshot
{
    /**
     * @param  list<Gpu>  $gpus
     * @param  array<int, GpuStats>  $gpuStats  keyed by GPU index
     * @param  string|null  $gpuError  why the GPU list is empty, if it failed
     * @param  list<StrataPreset>  $presets
     * @param  string|null  $openCodeUrl  address of the running service, null when stopped
     */
    public function __construct(
        public readonly SystemStats $system = new SystemStats,
        public readonly array $gpus = [],
        public readonly array $gpuStats = [],
        public readonly ?string $gpuError = null,
        public readonly StrataStatus $strata = new StrataStatus,
        public readonly array $presets = [],
        public readonly bool $openCodeInstalled = false,
        public readonly ?string $openCodeUrl = null,
        public readonly ?int $uptimeSeconds = null,
    ) {}

    /**
     * The GPU that does the work: the first dedicated one, else the first.
     */
    public function primaryGpu(): ?Gpu
    {
        foreach ($this->gpus as $gpu) {
            if ($gpu->isDedicated()) {
                return $gpu;
            }
        }

        return $this->gpus[0] ?? null;
    }

    public function primaryStats(): ?GpuStats
    {
        $gpu = $this->primaryGpu();

        return $gpu === null ? null : ($this->gpuStats[$gpu->index] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'system' => $this->system->toArray(),
            'gpus' => array_map(static fn (Gpu $gpu): array => $gpu->toArray(), $this->gpus),
            'gpuStats' => array_map(static fn (GpuStats $stats): array => $stats->toArray(), $this->gpuStats),
            'gpuError' => $this->gpuError,
            'strata' => $this->strata->toArray(),
            'presets' => array_map(static fn (StrataPreset $preset): array => $preset->toArray(), $this->presets),
            'openCodeInstalled' => $this->openCodeInstalled,
            'openCodeUrl' => $this->openCodeUrl,
            'uptimeSeconds' => $this->uptimeSeconds,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            system: SystemStats::fromArray($data['system'] ?? []),
            gpus: array_map(Gpu::fromArray(...), $data['gpus'] ?? []),
            gpuStats: array_map(GpuStats::fromArray(...), $data['gpuStats'] ?? []),
            gpuError: $data['gpuError'] ?? null,
            strata: StrataStatus::fromArray($data['strata'] ?? []),
            presets: array_map(StrataPreset::fromArray(...), $data['presets'] ?? []),
            openCodeInstalled: $data['openCodeInstalled'] ?? false,
            openCodeUrl: $data['openCodeUrl'] ?? null,
            uptimeSeconds: $data['uptimeSeconds'] ?? null,
        );
    }
}
