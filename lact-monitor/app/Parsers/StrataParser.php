<?php

namespace App\Parsers;

use App\Data\StrataPreset;
use App\Data\StrataStatus;

/**
 * Reads the JSON the `strata` CLI prints: `strata status --json` for live
 * telemetry, `strata launch --status` for what is being launched, and
 * `strata launch --list-presets` for the saved presets.
 */
class StrataParser
{
    /** Finished requests kept for the detail screen. */
    private const RECENT_LIMIT = 8;

    public function status(?string $statusJson, ?string $launchJson): StrataStatus
    {
        if ($statusJson === null && $launchJson === null) {
            return new StrataStatus(StrataStatus::MISSING);
        }

        $launch = $this->decode($launchJson)['running'][0] ?? null;
        $launchState = $launch['state'] ?? null;
        $slug = (string) ($launch['name'] ?? '');
        $snapshot = $this->decode($statusJson)['snapshot'] ?? null;

        // No telemetry: the server is not answering (yet).
        if (! is_array($snapshot)) {
            return new StrataStatus(
                match ($launchState) {
                    'starting', 'ready' => StrataStatus::STARTING,
                    'failed' => StrataStatus::FAILED,
                    default => StrataStatus::OFFLINE,
                },
                launch: $slug,
            );
        }

        $work = $snapshot['work'] ?? [];
        $slots = $this->slots($work['slots'] ?? []);
        $recent = $this->recent($snapshot['recent'] ?? []);
        $state = $this->state($snapshot, $slots);
        $sampledAt = $snapshot['sampled_at'] ?? null;
        $bootTime = $snapshot['instance']['boot_time'] ?? null;
        $busy = in_array($state, [StrataStatus::READING, StrataStatus::GENERATING], true);

        return new StrataStatus(
            state: $state,
            launch: $slug,
            model: $snapshot['model']['id'] ?? null,
            context: isset($snapshot['model']['context']) ? (int) $snapshot['model']['context'] : null,
            tokensPerSecond: $busy ? $this->liveSpeed($snapshot, $slots) : null,
            lastTokensPerSecond: $recent[0]['tokensPerSecond'] ?? null,
            active: (int) ($work['active'] ?? 0),
            queued: (int) ($work['queued'] ?? 0),
            slots: $slots,
            recent: $recent,
            uptimeSeconds: $sampledAt !== null && $bootTime !== null ? max(0, (int) ($sampledAt - $bootTime)) : null,
            totalRequests: (int) ($snapshot['totals']['requests'] ?? 0),
            totalOutputTokens: (int) ($snapshot['totals']['output_tokens'] ?? 0),
            totalPromptTokens: (int) ($snapshot['totals']['prompt_tokens'] ?? 0),
        );
    }

    /**
     * @return list<StrataPreset> most recently used first, as Strata lists them
     */
    public function presets(?string $json): array
    {
        $presets = [];

        foreach ($this->decode($json)['presets'] ?? [] as $preset) {
            if (! is_array($preset) || ! is_string($preset['name'] ?? null)) {
                continue;
            }

            // Named fields only: the entry also holds the preset's API key.
            $presets[] = new StrataPreset(
                name: $preset['name'],
                model: (string) ($preset['model'] ?? ''),
                family: (string) ($preset['family'] ?? ''),
                context: isset($preset['context']) ? (int) $preset['context'] : null,
                vision: ! in_array($preset['vision'] ?? null, [null, 'off'], true),
            );
        }

        return $presets;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  list<array{state: string, heldTokens: int, generated: int|null, tokensPerSecond: float|null}>  $slots
     */
    private function state(array $snapshot, array $slots): string
    {
        $states = array_column($slots, 'state');

        return match (true) {
            ($snapshot['instance']['state'] ?? null) === 'draining' => StrataStatus::STOPPING,
            ($snapshot['model']['loaded'] ?? true) === false => StrataStatus::STARTING,
            array_intersect(['generating', 'decoding'], $states) !== [] => StrataStatus::GENERATING,
            in_array('reading', $states, true) => StrataStatus::READING,
            ($snapshot['work']['active'] ?? 0) > 0 => StrataStatus::GENERATING,
            default => StrataStatus::IDLE,
        };
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  list<array{state: string, heldTokens: int, generated: int|null, tokensPerSecond: float|null}>  $slots
     */
    private function liveSpeed(array $snapshot, array $slots): ?float
    {
        $speed = $snapshot['rates']['answer_tok_s'] ?? null;

        if ($speed === null) {
            $speed = array_sum(array_column($slots, 'tokensPerSecond'));
        }

        return $speed > 0 ? round((float) $speed, 1) : null;
    }

    /**
     * @return list<array{state: string, heldTokens: int, generated: int|null, tokensPerSecond: float|null}>
     */
    private function slots(mixed $rows): array
    {
        return array_map(static fn (array $row): array => [
            'state' => (string) ($row['state'] ?? 'idle'),
            'heldTokens' => (int) ($row['held_tokens'] ?? $row['prompt_tokens'] ?? 0),
            'generated' => isset($row['generated']) ? (int) $row['generated'] : null,
            'tokensPerSecond' => isset($row['tok_s']) ? round((float) $row['tok_s'], 1) : null,
        ], array_values(array_filter((array) $rows, is_array(...))));
    }

    /**
     * @return list<array{time: int, promptTokens: int, outputTokens: int, duration: float, tokensPerSecond: float|null, finish: string}>
     */
    private function recent(mixed $rows): array
    {
        $rows = array_slice(array_values(array_filter((array) $rows, is_array(...))), 0, self::RECENT_LIMIT);

        return array_map(static function (array $row): array {
            $decodeMs = (float) ($row['decode_ms'] ?? 0);
            $output = (int) ($row['output_tokens'] ?? 0);

            return [
                'time' => (int) ($row['time'] ?? 0),
                'promptTokens' => (int) ($row['prompt_tokens'] ?? 0),
                'outputTokens' => $output,
                'duration' => (float) ($row['duration_s'] ?? 0),
                'tokensPerSecond' => $decodeMs > 0 ? round($output / $decodeMs * 1000, 1) : null,
                'finish' => (string) ($row['finish'] ?? ''),
            ];
        }, $rows);
    }

    /**
     * The JSON object in the CLI's output. `strata launch --status` prints
     * its human-readable line after the JSON, so only one line is decoded.
     *
     * @return array<string, mixed>
     */
    private function decode(?string $output): array
    {
        foreach (preg_split('/\R/', (string) $output) ?: [] as $line) {
            $decoded = str_starts_with($line, '{') ? json_decode($line, true) : null;

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }
}
