<?php

namespace App\Ssh\Commands;

use App\Parsers\SystemStatsParser;
use App\Ssh\CommandResult;
use App\Ssh\SshClient;

/**
 * Reads the lab machine's system stats in a single SSH round trip:
 * two /proc/stat samples a second apart (CPU usage), /proc/loadavg,
 * `free -b` (memory) and temperatures (`sensors -j`, falling back to
 * /sys/class/thermal). The blocks are tagged with `__HLC_SECTION`
 * markers so {@see SystemStatsParser} can split them.
 *
 * Runs without sudo: everything read here is world-readable, and a
 * sudo'd wrapper would only slow the poll down.
 */
class SystemStatsCommand implements RemoteCommand
{
    public function execute(SshClient $ssh): CommandResult
    {
        $script = <<<'SH'
printf '__HLC_SECTION cpu1\n'
grep -E '^cpu' /proc/stat
sleep 1
printf '__HLC_SECTION cpu2\n'
grep -E '^cpu' /proc/stat
printf '__HLC_SECTION load\n'
cat /proc/loadavg
printf '__HLC_SECTION mem\n'
free -b
printf '__HLC_SECTION temps\n'
if command -v sensors >/dev/null 2>&1; then
  sensors -j 2>/dev/null
else
  for z in /sys/class/thermal/thermal_zone*; do
    if [ -e "$z/type" ]; then
      printf '%s %s\n' "$(cat "$z/type")" "$(cat "$z/temp")"
    fi
  done
fi
SH;

        return $ssh->run('sh -c '.escapeshellarg($script), withSudo: false);
    }
}
