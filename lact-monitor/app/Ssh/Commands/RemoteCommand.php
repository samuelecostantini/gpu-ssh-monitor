<?php

namespace App\Ssh\Commands;

use App\Ssh\CommandResult;
use App\Ssh\SshClient;

/**
 * A single remote operation, encapsulated as an object (command pattern).
 * Every lact-related remote call lives in its own class so the exact CLI
 * syntax is isolated in one place per operation.
 */
interface RemoteCommand
{
    /**
     * Execute the command over the given SSH connection.
     */
    public function execute(SshClient $ssh): CommandResult;
}
