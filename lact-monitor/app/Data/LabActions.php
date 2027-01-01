<?php

namespace App\Data;

use App\Ssh\Commands\PowerOffCommand;
use App\Ssh\Commands\RunActionCommand;

/**
 * The commands behind the Actions tab.
 *
 * Each one is a shell command run detached on the lab machine (see
 * {@see RunActionCommand}) while its output streams into the terminal
 * modal. Powering off is separate, in {@see PowerOffCommand}, because it
 * may need the password and ends the connection.
 */
final class LabActions
{
    /**
     * Start a saved Strata preset and return once it serves. With $replace
     * a model that is already running is stopped first; without it Strata
     * refuses rather than interrupting answers in progress.
     */
    public static function launchStrata(string $preset, bool $replace = false): string
    {
        return 'strata launch --preset '.escapeshellarg($preset).' --no-tui'.($replace ? ' --restart' : '');
    }

    public static function stopStrata(): string
    {
        return 'strata launch --stop';
    }

    /**
     * Start the OpenCode background service, leaving a running one alone:
     * another OpenCode version may own it and have sessions open.
     */
    public static function startOpenCode(): string
    {
        return <<<'SH'
url=$(opencode service status 2>/dev/null)
case "$url" in
  http*) echo "OpenCode is already running at $url" ;;
  *) opencode service start && echo "OpenCode: $(opencode service status)" ;;
esac
SH;
    }

    public static function startCosyra(): string
    {
        return 'systemctl --user start cosyra-remote && echo "cosyra-remote: $(systemctl --user is-active cosyra-remote)"';
    }
}
