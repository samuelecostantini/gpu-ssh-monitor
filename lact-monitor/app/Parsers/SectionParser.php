<?php

namespace App\Parsers;

/**
 * Splits the output of a multi-part remote script into its blocks. Each
 * block starts with a `__HLC_SECTION <name>` marker line.
 */
final class SectionParser
{
    public const MARKER = '__HLC_SECTION';

    /**
     * @return array<string, string> section name => trimmed body
     */
    public static function split(string $output): array
    {
        $parts = preg_split('/^'.self::MARKER.' (\w+)\r?$/m', $output, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return [];
        }

        $sections = [];

        // $parts alternates: [pre-body, name, body, name, body, ...]
        for ($i = 1; $i < count($parts); $i += 2) {
            $sections[$parts[$i]] = trim($parts[$i + 1]);
        }

        return $sections;
    }
}
