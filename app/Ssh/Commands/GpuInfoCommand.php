<?php

namespace App\Ssh\Commands;

use App\Ssh\CommandResult;
use App\Ssh\SshClient;

/**
 * Reads detailed information for one GPU ("Key: Value" blocks).
 *
 * The GPU is addressed by its index in `lact cli list-gpus` output
 * (lact accepts an index or the full PCI id for --gpu-id).
 */
class GpuInfoCommand implements RemoteCommand
{
    public function __construct(private readonly int|string $gpuId) {}

    public function execute(SshClient $ssh): CommandResult
    {
        return $ssh->run('lact cli --gpu-id='.$this->gpuId.' info');
    }
}
