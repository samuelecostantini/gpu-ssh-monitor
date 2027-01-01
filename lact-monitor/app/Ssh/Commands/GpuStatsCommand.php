<?php

namespace App\Ssh\Commands;

use App\Ssh\CommandResult;
use App\Ssh\RemoteScript;
use App\Ssh\SshClient;

/**
 * Reads live statistics for one GPU (clocks, power, temperatures,
 * VRAM usage, throttling, fan).
 *
 * The GPU is addressed by its index in `lact cli list-gpus` output
 * (lact accepts an index or the full PCI id for --gpu-id).
 *
 * Some cards get no power line from `lact`, so wattage and load are also
 * read from sysfs, as extra `Sysfs …` lines.
 */
class GpuStatsCommand implements RemoteCommand
{
    /**
     * Defines `gpu_stats <index>`. Expects $LACT (the lact command line) and
     * $gpus (the output of `lact cli list-gpus`).
     */
    public const SHELL_FUNCTION = <<<'SH'
gpu_stats() {
  timeout 5 $LACT cli --gpu-id="$1" stats || return
  pci=$(printf '%s\n' "$gpus" | sed -n "s/^ *$1: .*-\([0-9A-Fa-f]*:[0-9A-Fa-f]*:[0-9A-Fa-f]*\.[0-9]*\) .*/\1/p")
  sys="/sys/bus/pci/devices/$pci"
  if [ -n "$pci" ] && [ -d "$sys" ]; then
    printf '\nSysfs Busy: %s\n' "$(cat "$sys/gpu_busy_percent" 2>/dev/null)"
    printf 'Sysfs Power: %s / %s\n' \
      "$(cat "$sys"/hwmon/hwmon*/power1_average "$sys"/hwmon/hwmon*/power1_input 2>/dev/null | head -n 1)" \
      "$(cat "$sys"/hwmon/hwmon*/power1_cap 2>/dev/null | head -n 1)"
  fi
}
SH;

    public function __construct(private readonly int|string $gpuId) {}

    public function execute(SshClient $ssh): CommandResult
    {
        $lact = $ssh->usesSudo() ? 'sudo -n lact' : 'lact';
        $script = 'LACT="'.$lact.'"; gpus=$($LACT cli list-gpus 2>/dev/null)'.'
'
            .self::SHELL_FUNCTION.'
'
            .'gpu_stats '.escapeshellarg((string) $this->gpuId);

        return $ssh->run(RemoteScript::command($script), withSudo: false);
    }
}
