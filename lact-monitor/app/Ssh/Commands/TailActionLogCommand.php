<?php

namespace App\Ssh\Commands;

use App\Ssh\CommandResult;
use App\Ssh\SshClient;

/**
 * Reads the bytes an action log gained since the previous poll:
 * `tail -c +<offset+1>` from the first unconsumed byte. stderr is
 * silenced inside the subshell because SshClient::run() appends `2>&1`,
 * which would otherwise merge "file not created yet" noise from the race
 * between action start and first poll into the output.
 *
 * Runs without the host's sudo wrapper — the log is written by the SSH
 * user (see {@see RunActionCommand}).
 */
class TailActionLogCommand implements RemoteCommand
{
    public function __construct(
        private readonly string $logPath,
        private readonly int $offset,
    ) {}

    public function execute(SshClient $ssh): CommandResult
    {
        $script = 'tail -c +'.($this->offset + 1).' '.escapeshellarg($this->logPath).' 2>/dev/null; true';

        return $ssh->run('sh -c '.escapeshellarg($script), withSudo: false);
    }
}
