<?php

namespace App\Ssh\Commands;

use App\Parsers\ActionLogParser;
use App\Ssh\CommandResult;
use App\Ssh\SshClient;

/**
 * Starts a remote action detached from the SSH session and returns at
 * once: `nohup sh -c '…' >log 2>&1 </dev/null &` writes everything the
 * action prints into a log file that {@see TailActionLogCommand} polls,
 * so closing the modal (or the app) never kills the running command.
 *
 * The wrapped command appends a `__HLC_EXIT:<code>` sentinel line when
 * it finishes, which is how the tail poll learns the exit status.
 *
 * Runs without the host's sudo wrapper: actions carry their own
 * privileges (poweroff uses `sudo -n` inside the command), and a sudo'd
 * wrapper would write the log as root, unreadable for the tail poll.
 */
class RunActionCommand implements RemoteCommand
{
    public function __construct(
        private readonly string $command,
        private readonly string $logPath,
    ) {}

    public function execute(SshClient $ssh): CommandResult
    {
        $inner = $this->command.'; __rc=$?; printf "\n'.ActionLogParser::SENTINEL.'%s\n" "$__rc"; exit "$__rc"';

        return $ssh->run(
            'nohup sh -c '.escapeshellarg($inner)
                .' >'.escapeshellarg($this->logPath).' 2>&1 </dev/null & echo __HLC_STARTED',
            withSudo: false,
        );
    }
}
