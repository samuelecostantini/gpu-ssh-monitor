<?php

namespace App\Data;

/**
 * What the Strata inference server on the host is doing right now.
 */
class StrataStatus
{
    public const MISSING = 'missing';

    public const OFFLINE = 'offline';

    public const STARTING = 'starting';

    public const FAILED = 'failed';

    public const IDLE = 'idle';

    public const READING = 'reading';

    public const GENERATING = 'generating';

    public const STOPPING = 'stopping';

    /**
     * @param  string  $launch  slug of the running preset, '' when unknown
     * @param  float|null  $tokensPerSecond  live speed, null while idle
     * @param  float|null  $lastTokensPerSecond  speed of the newest finished request
     * @param  list<array{state: string, heldTokens: int, generated: int|null, tokensPerSecond: float|null}>  $slots
     * @param  list<array{time: int, promptTokens: int, outputTokens: int, duration: float, tokensPerSecond: float|null, finish: string}>  $recent
     */
    public function __construct(
        public readonly string $state = self::MISSING,
        public readonly string $launch = '',
        public readonly ?string $model = null,
        public readonly ?int $context = null,
        public readonly ?float $tokensPerSecond = null,
        public readonly ?float $lastTokensPerSecond = null,
        public readonly int $active = 0,
        public readonly int $queued = 0,
        public readonly array $slots = [],
        public readonly array $recent = [],
        public readonly ?int $uptimeSeconds = null,
        public readonly int $totalRequests = 0,
        public readonly int $totalOutputTokens = 0,
        public readonly int $totalPromptTokens = 0,
    ) {}

    /**
     * Whether a model is loaded and answers requests.
     */
    public function isServing(): bool
    {
        return in_array($this->state, [self::IDLE, self::READING, self::GENERATING], true);
    }

    /**
     * Whether something of Strata occupies the host: serving, or on its way.
     */
    public function isUp(): bool
    {
        return $this->isServing() || in_array($this->state, [self::STARTING, self::STOPPING], true);
    }

    public function isInstalled(): bool
    {
        return $this->state !== self::MISSING;
    }

    public function label(): string
    {
        return match ($this->state) {
            self::MISSING => 'Not installed',
            self::OFFLINE => 'Stopped',
            self::STARTING => 'Loading model',
            self::FAILED => 'Failed to start',
            self::READING => 'Reading prompt',
            self::GENERATING => 'Generating',
            self::STOPPING => 'Stopping',
            default => 'Ready',
        };
    }

    /**
     * Tokens the conversation in the fullest slot holds.
     */
    public function contextUsed(): int
    {
        return $this->slots === [] ? 0 : max(array_column($this->slots, 'heldTokens'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $float = static fn (string $key): ?float => isset($data[$key]) ? (float) $data[$key] : null;

        return new self(
            state: $data['state'] ?? self::MISSING,
            launch: $data['launch'] ?? '',
            model: $data['model'] ?? null,
            context: $data['context'] ?? null,
            tokensPerSecond: $float('tokensPerSecond'),
            lastTokensPerSecond: $float('lastTokensPerSecond'),
            active: $data['active'] ?? 0,
            queued: $data['queued'] ?? 0,
            slots: $data['slots'] ?? [],
            recent: $data['recent'] ?? [],
            uptimeSeconds: $data['uptimeSeconds'] ?? null,
            totalRequests: $data['totalRequests'] ?? 0,
            totalOutputTokens: $data['totalOutputTokens'] ?? 0,
            totalPromptTokens: $data['totalPromptTokens'] ?? 0,
        );
    }
}
