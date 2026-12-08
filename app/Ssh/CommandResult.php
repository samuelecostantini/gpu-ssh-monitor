<?php

namespace App\Ssh;

/**
 * The outcome of a single remote command execution.
 */
class CommandResult
{
    public function __construct(
        public readonly int $exitCode,
        public readonly string $output,
        public readonly ?string $error = null,
    ) {}

    /**
     * A result meaning the command could not be run at all
     * (connection, authentication or timeout failure).
     */
    public static function failure(string $error, int $exitCode = -1): self
    {
        return new self($exitCode, '', $error);
    }

    public function successful(): bool
    {
        return $this->error === null && $this->exitCode === 0;
    }

    /**
     * The command output trimmed of surrounding whitespace.
     */
    public function trimmedOutput(): string
    {
        return trim($this->output);
    }
}
