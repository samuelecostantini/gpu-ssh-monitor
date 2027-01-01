<?php

namespace App\Data;

/**
 * A launch preset saved in Strata on the host. Deliberately carries no API
 * key: the preset file on the host has it, the app never needs it.
 */
class StrataPreset
{
    public function __construct(
        public readonly string $name,
        public readonly string $model = '',
        public readonly string $family = '',
        public readonly ?int $context = null,
        public readonly bool $vision = false,
    ) {}

    /**
     * The name Strata gives the running launch of this preset.
     */
    public function slug(): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($this->name)), '-');
    }

    /**
     * A line like "qwen4-35b-a3b · Balanced · 128K context · vision".
     */
    public function summary(): string
    {
        return implode(' · ', array_filter([
            $this->family,
            $this->model,
            $this->context !== null ? intdiv($this->context, 1024).'K context' : '',
            $this->vision ? 'vision' : '',
        ]));
    }

    /**
     * @return array{name: string, model: string, family: string, context: int|null, vision: bool}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'model' => $this->model,
            'family' => $this->family,
            'context' => $this->context,
            'vision' => $this->vision,
        ];
    }

    /**
     * @param  array{name: string, model?: string, family?: string, context?: int|null, vision?: bool}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'],
            model: $data['model'] ?? '',
            family: $data['family'] ?? '',
            context: $data['context'] ?? null,
            vision: $data['vision'] ?? false,
        );
    }
}
