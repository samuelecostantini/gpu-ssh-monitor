<?php

namespace App\Ssh\Commands;

use App\Ssh\CommandResult;
use App\Ssh\RemoteScript;
use App\Ssh\SshClient;

/**
 * Powers the lab machine off, trying the least privileged way first:
 *
 *  1. Through the user's systemd manager. While someone is logged in at the
 *     desktop, polkit lets that session power off without a password.
 *  2. `sudo -n`, for hosts with a NOPASSWD rule.
 *  3. `sudo -S` with the SSH password, for a machine nobody is logged in to.
 *     The password goes over the encrypted channel's stdin when the script
 *     asks for it, never on a command line where `ps` would show it.
 */
class PowerOffCommand implements RemoteCommand
{
    public const ACCEPTED = '__HLC_POWEROFF_ACCEPTED';

    private const PASSWORD_PROMPT = '__HLC_PASSWORD_PROMPT';

    private const SCRIPT = <<<'SH'
accepted() { echo __HLC_POWEROFF_ACCEPTED; exit 0; }
systemd-run --user --quiet --collect --wait systemctl poweroff >/dev/null 2>&1 && accepted
sudo -n systemctl poweroff >/dev/null 2>&1 && accepted
echo __HLC_PASSWORD_PROMPT
IFS= read -r password
printf '%s\n' "$password" | sudo -S -p '' systemctl poweroff 2>&1 && accepted
exit 1
SH;

    public function execute(SshClient $ssh): CommandResult
    {
        $result = $ssh->runAnswering(
            RemoteScript::command(self::SCRIPT),
            self::PASSWORD_PROMPT,
        );

        return new CommandResult(
            $result->exitCode,
            trim(str_replace(self::PASSWORD_PROMPT, '', $result->output)),
            $result->error,
        );
    }

    /**
     * Whether the host accepted the request. The link may drop before the
     * exit status arrives, so the marker counts on its own.
     */
    public static function accepted(CommandResult $result): bool
    {
        return str_contains($result->output, self::ACCEPTED);
    }
}
