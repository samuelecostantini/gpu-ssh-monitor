<?php

namespace App\Data;

use App\Ssh\Commands\RunActionCommand;

/**
 * The catalog of remote actions the Actions tab offers.
 *
 * Each action is a plain shell command run detached on the lab machine
 * (see {@see RunActionCommand}); its output streams
 * into the terminal modal. Edit the `command` strings here to point at
 * the real services — the placeholders below are deliberate stand-ins.
 *
 * `poweroff` needs passwordless sudo for the SSH user:
 *   samuele ALL=(ALL) NOPASSWD: /usr/bin/systemctl poweroff
 * in /etc/sudoers.d. Without it `sudo -n` fails fast and the modal
 * shows the error instead of powering the machine off.
 */
final class LabActions
{
    /**
     * @return list<array{key: string, label: string, description: string, ios: string, android: string, command: string, destructive: bool}>
     */
    public static function all(): array
    {
        return [
            [
                'key' => 'strata',
                'label' => 'Launch Strata',
                'description' => 'Placeholder — the real launch command arrives with step 2.',
                'ios' => 'sparkles',
                'android' => 'auto_awesome',
                'command' => 'echo "Strata is not wired up yet — set the real command in app/Data/LabActions.php"',
                'destructive' => false,
            ],
            [
                'key' => 'opencode',
                'label' => 'Start OpenCode service',
                'description' => 'systemctl --user start opencode',
                'ios' => 'terminal',
                'android' => 'terminal',
                'command' => 'systemctl --user start opencode',
                'destructive' => false,
            ],
            [
                'key' => 'poweroff',
                'label' => 'Power off the lab machine',
                'description' => 'sudo -n systemctl poweroff — the stream ends when the link drops.',
                'ios' => 'power',
                'android' => 'power',
                'command' => 'sudo -n systemctl poweroff',
                'destructive' => true,
            ],
            [
                'key' => 'cosyra',
                'label' => 'Start cosyra remote',
                'description' => 'Placeholder — adjust the command in app/Data/LabActions.php.',
                'ios' => 'desktopcomputer',
                'android' => 'desktop_windows',
                'command' => 'systemctl --user start cosyra',
                'destructive' => false,
            ],
        ];
    }

    /**
     * @return array{key: string, label: string, description: string, ios: string, android: string, command: string, destructive: bool}|null
     */
    public static function find(string $key): ?array
    {
        foreach (self::all() as $action) {
            if ($action['key'] === $key) {
                return $action;
            }
        }

        return null;
    }
}
