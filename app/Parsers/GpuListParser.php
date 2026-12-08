<?php

namespace App\Parsers;

use App\Data\Gpu;

/**
 * Parses `lact cli list-gpus` output into {@see Gpu} objects.
 *
 * Expected line format:
 *   0: 10DE:2704-1462:5110-0000:09:00.0 (GeForce RTX 4080) [Dedicated]
 */
class GpuListParser
{
    private const LINE_PATTERN = '/^\s*(\d+):\s*'
        .'([0-9A-Fa-f]{4}):([0-9A-Fa-f]{4})-([0-9A-Fa-f]{4}):([0-9A-Fa-f]{4})-'
        .'([0-9A-Fa-f]{4}:[0-9A-Fa-f]{2}:[0-9A-Fa-f]{2}\.\w+)\s*'
        .'\((.+?)\)'
        .'(?:\s*\[([^\]]+)])?\s*$/u';

    /**
     * @return list<Gpu>
     */
    public function parse(string $output): array
    {
        $gpus = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            if (! preg_match(self::LINE_PATTERN, $line, $matches)) {
                continue;
            }

            $gpus[] = new Gpu(
                index: (int) $matches[1],
                pciId: $matches[2].':'.$matches[3].'-'.$matches[4].':'.$matches[5].'-'.$matches[6],
                name: $matches[7],
                gpuType: ($matches[8] ?? '') !== '' ? $matches[8] : null,
            );
        }

        return $gpus;
    }
}
