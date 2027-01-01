<?php

namespace App\Parsers;

use App\Data\LabSnapshot;
use App\Ssh\Commands\LabSnapshotCommand;

/**
 * Turns the sectioned output of {@see LabSnapshotCommand} into a
 * {@see LabSnapshot}.
 */
class LabSnapshotParser
{
    public function parse(string $output): LabSnapshot
    {
        $sections = SectionParser::split($output);
        $gpuOutput = $sections['gpus'] ?? '';
        $gpus = (new GpuListParser)->parse($gpuOutput);
        $gpuStats = [];

        foreach ($gpus as $gpu) {
            $stats = (new GpuStatsParser)->parse($sections['gpu_'.$gpu->index] ?? '');

            if (! $stats->isEmpty()) {
                $gpuStats[$gpu->index] = $stats;
            }
        }

        $strata = new StrataParser;
        $openCode = $sections['opencode'] ?? null;

        return new LabSnapshot(
            system: (new SystemStatsParser)->parse($output),
            gpus: $gpus,
            gpuStats: $gpuStats,
            gpuError: $gpus === [] && $gpuOutput !== '' ? $gpuOutput : null,
            strata: $strata->status($sections['strata_status'] ?? null, $sections['strata_launch'] ?? null),
            presets: $strata->presets($sections['strata_presets'] ?? null),
            openCodeInstalled: $openCode !== null,
            openCodeUrl: preg_match('~https?://\S+~', (string) $openCode, $m) === 1 ? $m[0] : null,
            uptimeSeconds: isset($sections['uptime']) ? (int) $sections['uptime'] : null,
        );
    }
}
