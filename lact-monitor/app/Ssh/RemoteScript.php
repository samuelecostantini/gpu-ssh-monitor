<?php

namespace App\Ssh;

use App\Parsers\ActionLogParser;

/**
 * Wraps shell snippets so they behave over a non-interactive SSH session.
 *
 * sshd starts such a session without the user's profile, so tools installed
 * per user (`strata`, `opencode`) are not on PATH, and `systemctl --user`
 * cannot find its bus unless XDG_RUNTIME_DIR is set.
 */
final class RemoteScript
{
    private const PRELUDE = 'PATH="$HOME/.local/bin:$HOME/.opencode/bin:$PATH"; '
        .'XDG_RUNTIME_DIR="${XDG_RUNTIME_DIR:-/run/user/$(id -u)}"; '
        .'export PATH XDG_RUNTIME_DIR; ';

    /**
     * The script with the environment prelude, ready to be passed to `sh -c`.
     */
    public static function withEnvironment(string $script): string
    {
        return self::PRELUDE.$script;
    }

    /**
     * A complete `sh -c '…'` command line for the script.
     */
    public static function command(string $script): string
    {
        return 'sh -c '.escapeshellarg(self::withEnvironment($script));
    }

    /**
     * $script followed by the sentinel line that tells
     * {@see ActionLogParser} it ended, and how. The subshell keeps an `exit`
     * inside $script from skipping the sentinel.
     */
    public static function reportingExitCode(string $script): string
    {
        return self::withEnvironment("(\n".$script."\n)")."\n"
            .'__rc=$?; printf "\n'.ActionLogParser::SENTINEL.'%s\n" "$__rc"; exit "$__rc"';
    }
}
