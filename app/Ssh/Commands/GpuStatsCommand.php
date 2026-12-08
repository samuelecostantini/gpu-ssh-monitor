<?php

namespace App\Ssh\Commands;

use App\Ssh\CommandResult;
use App\Ssh\SshClient;

/**
 * Reads live statistics for one GPU (clocks, power, temperatures,
 * VRAM usage, throttling, fan).
 *
 * The GPU is addressed by its index in `lact cli list-gpus` output
 * (lact accepts an index or the full PCI id for --gpu-id).
 */
class GpuStatsCommand implements RemoteCommand
{
    public function __construct(private readonly int|string $gpuId) {}

    public function execute(SshClient $ssh): CommandResult
    {
        return $ssh->run('lact cli --gpu-id='.$this->gpuId.' stats');
    }
}
