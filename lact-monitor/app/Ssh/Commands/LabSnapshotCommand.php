<?php

namespace App\Ssh\Commands;

use App\Parsers\LabSnapshotParser;
use App\Ssh\CommandResult;
use App\Ssh\RemoteScript;
use App\Ssh\SshClient;

/**
 * Reads everything the dashboard shows in a single SSH round trip: CPU,
 * memory, temperatures, every GPU, Strata's telemetry and saved presets,
 * and whether the OpenCode service runs. One login per poll instead of one
 * per value keeps the refresh fast over a VPN.
 *
 * The blocks are tagged with `__HLC_SECTION` markers, split again by
 * {@see LabSnapshotParser}. A tool that is missing or fails only leaves its
 * own block empty. Only `lact` uses the host's sudo setting.
 *
 * The raw output contains the presets' API keys: parse it where it was
 * fetched and never log it or hand it to the UI.
 */
class LabSnapshotCommand implements RemoteCommand
{
    private const SCRIPT = <<<'SH'
section() { printf '\n__HLC_SECTION %s\n' "$1"; }
section uptime
cat /proc/uptime
section cpu1
grep -E '^cpu' /proc/stat
sleep 1
section cpu2
grep -E '^cpu' /proc/stat
section load
cat /proc/loadavg
section mem
LC_ALL=C free -b
section temps
if command -v sensors >/dev/null 2>&1; then
  sensors -j 2>/dev/null
else
  for z in /sys/class/thermal/thermal_zone*; do
    if [ -e "$z/type" ]; then
      printf '%s %s\n' "$(cat "$z/type")" "$(cat "$z/temp")"
    fi
  done
fi
section gpus
gpus=$(timeout 5 $LACT cli list-gpus 2>&1)
printf '%s\n' "$gpus"
for i in $(printf '%s\n' "$gpus" | sed -n 's/^ *\([0-9][0-9]*\): .*/\1/p'); do
  section "gpu_$i"
  gpu_stats "$i" 2>/dev/null
done
if command -v strata >/dev/null 2>&1; then
  section strata_status
  timeout 5 strata status --json 2>/dev/null
  section strata_launch
  timeout 5 strata launch --status --output json 2>/dev/null
  section strata_presets
  timeout 5 strata launch --list-presets --output json 2>/dev/null
fi
if command -v opencode >/dev/null 2>&1; then
  section opencode
  timeout 5 opencode service status 2>/dev/null
fi
true
SH;

    public function execute(SshClient $ssh): CommandResult
    {
        $lact = $ssh->usesSudo() ? 'sudo -n lact' : 'lact';

        return $ssh->run(
            RemoteScript::command('LACT="'.$lact.'"; '.GpuStatsCommand::SHELL_FUNCTION."\n".self::SCRIPT),
            withSudo: false,
        );
    }
}
