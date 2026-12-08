<?php

namespace App\Ssh\Commands;

use App\Ssh\CommandResult;
use App\Ssh\SshClient;

/**
 * Checks whether the `lact` CLI is installed and reachable on the host.
 */
class CheckLactInstalledCommand implements RemoteCommand
{
    public function execute(SshClient $ssh): CommandResult
    {
        return $ssh->run('command -v lact >/dev/null 2>&1 && echo "lact: installed" || echo "lact: missing"');
    }

    public function isInstalled(CommandResult $result): bool
    {
        return $result->successful() && str_contains($result->trimmedOutput(), 'installed');
    }
}
