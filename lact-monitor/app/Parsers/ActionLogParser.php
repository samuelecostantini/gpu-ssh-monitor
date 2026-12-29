<?php

namespace App\Parsers;

use App\Ssh\Commands\TailActionLogCommand;

/**
 * Splits the raw bytes a {@see TailActionLogCommand}
 * read out of an action log into what is safe to show and what must be
 * held back until the next poll.
 *
 * Two rules apply:
 *  - A trailing line without its newline is incomplete (the command is
 *    still mid-write): it is returned as `partial` and must NOT be added
 *    to the consumed byte count, or those bytes would never be shown.
 *  - When the wrapped command finishes it appends a `__HLC_EXIT:<code>`
 *    sentinel line; that line ends the stream and its code is returned
 *    as `exitCode` instead of being shown as output.
 */
class ActionLogParser
{
    public const SENTINEL = '__HLC_EXIT:';

    /**
     * @return array{content: string, partial: string, exitCode: int|null}
     *                                                                     `content` — complete lines ready to display and to count
     *                                                                     towards the consumed offset; `partial` — held-back tail;
     *                                                                     `exitCode` — the sentinel's code, or null while running
     */
    public static function consume(string $chunk): array
    {
        $chunk = str_replace("\r\n", "\n", $chunk);

        $exitCode = null;
        $content = $chunk;

        if (preg_match('/\n'.preg_quote(self::SENTINEL).'(\d+)/', $chunk, $m, PREG_OFFSET_CAPTURE) === 1) {
            $exitCode = (int) $m[1][0];
            // Keep the sentinel's leading newline: it terminates the last
            // output line, so that line is complete with it included;
            // everything from the sentinel on is bookkeeping.
            $content = substr($chunk, 0, $m[0][1] + 1);
        }

        $lastNewline = strrpos($content, "\n");

        if ($exitCode !== null) {
            // The sentinel's leading newline terminated the last line, so
            // everything before it is complete even without a trailing \n.
            return ['content' => $content, 'partial' => '', 'exitCode' => $exitCode];
        }

        if ($lastNewline === false) {
            return ['content' => '', 'partial' => $content, 'exitCode' => null];
        }

        return [
            'content' => substr($content, 0, $lastNewline + 1),
            'partial' => substr($content, $lastNewline + 1),
            'exitCode' => $exitCode,
        ];
    }
}
