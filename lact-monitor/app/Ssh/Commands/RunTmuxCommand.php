<?php

namespace App\Ssh\Commands;

use App\Parsers\ActionLogParser;
use App\Ssh\CommandResult;
use App\Ssh\SshClient;

/**
 * Starts a custom one-off command detached inside a tmux session on the
 * host and returns at once: `tmux new-session -d` forks the session off
 * the SSH connection, so closing the modal (or the app) never kills the
 * running command, and the session can be found again on the host with
 * `tmux ls` until its command exits.
 *
 * Everything the command prints is redirected into the same action log
 * file {@see RunActionCommand} uses, and the wrapped command appends a
 * `__HLC_EXIT:<code>` sentinel line when it finishes — that is how
 * {@see TailActionLogCommand} and the terminal modal learn the output
 * and the exit status. When the command exits the tmux session ends by
 * itself, so no cleanup is needed.
 *
 * Runs without the host's sudo wrapper: custom commands carry their own
 * privileges, and a sudo'd wrapper would write the log as root,
 * unreadable for the tail poll.
 */
class RunTmuxCommand implements RemoteCommand
{
    public function __construct(
        private readonly string $command,
        private readonly string $logPath,
        private readonly string $sessionName,
    ) {}

    public function execute(SshClient $ssh): CommandResult
    {
        $inner = $this->command.'; __rc=$?; printf "\n'.ActionLogParser::SENTINEL.'%s\n" "$__rc"; exit "$__rc"';

        // tmux runs its command argument through the shell, so the
        // redirection to the log file lives inside that argument.
        $runner = 'sh -c '.escapeshellarg($inner).' >'.escapeshellarg($this->logPath).' 2>&1';

        return $ssh->run(
            'tmux new-session -d -s '.escapeshellarg($this->sessionName).' '.escapeshellarg($runner),
            withSudo: false,
        );
    }
}
