<?php

namespace App\Ssh\Commands;

use App\Ssh\CommandResult;
use App\Ssh\SshClient;

/**
 * Lists the GPUs known to the lact daemon.
 *
 * Output lines look like:
 *   0: 10DE:2704-1462:5110-0000:09:00.0 (GeForce RTX 4080) [Dedicated]
 */
class ListGpusCommand implements RemoteCommand
{
    public function execute(SshClient $ssh): CommandResult
    {
        return $ssh->run('lact cli list-gpus');
    }
}
