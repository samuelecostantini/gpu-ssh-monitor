<?php

namespace App\Parsers;

use App\Data\GpuInfo;

/**
 * Parses `lact cli info` output: a "GPU <id>:" header, a line of "="
 * characters, then "Key: Value" attribute lines.
 */
class GpuInfoParser
{
    public function parse(string $output): GpuInfo
    {
        $attributes = [];
        $gpuId = null;

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '=')) {
                continue;
            }

            if (preg_match('/^GPU\s+(.+?):\s*$/', $line, $matches)) {
                $gpuId = trim($matches[1]);

                continue;
            }

            if (! str_contains($line, ':')) {
                continue;
            }

            [$key, $value] = explode(':', $line, 2);
            $key = trim($key);
            $value = trim($value);

            if ($key === '' || $value === '') {
                continue;
            }

            $attributes[$key] = $value;
        }

        return new GpuInfo($attributes, $gpuId);
    }
}
