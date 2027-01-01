<?php

namespace App\Ssh;

use App\Models\Host;
use phpseclib4\Exception\ServiceUnavailableException;
use phpseclib4\Net\SSH2;
use Throwable;

/**
 * Thin wrapper around a pure-PHP SSH2 connection (phpseclib) that runs a
 * single command per instance and returns a {@see CommandResult} instead of
 * throwing, so screens can render failures as UI state.
 */
class SshClient
{
    public function __construct(
        private readonly string $host,
        private readonly int $port = 22,
        private readonly string $username = '',
        private readonly string $password = '',
        private readonly bool $useSudo = false,
        private readonly int $timeout = 10,
    ) {}

    /**
     * Build a client from a stored {@see Host} model (password is
     * transparently decrypted by the model's encrypted cast).
     */
    public static function forHost(Host $host): self
    {
        return new self(
            host: $host->host,
            port: $host->port,
            username: $host->user,
            password: $host->password,
            useSudo: $host->use_sudo,
        );
    }

    /**
     * Whether the host is configured to run `lact` through sudo.
     */
    public function usesSudo(): bool
    {
        return $this->useSudo;
    }

    /**
     * Run a command on the remote host. Never throws: connection,
     * authentication and execution problems all come back as a failed
     * {@see CommandResult}.
     *
     * $withSudo prefixes `sudo -n` when the host is configured for it.
     * Remote actions pass false: they define their own privileges (the
     * poweroff action carries its own `sudo -n`) and a sudo'd wrapper
     * would write the action log as root, unreadable for the tail poll.
     */
    public function run(string $command, bool $withSudo = true): CommandResult
    {
        if ($withSudo && $this->useSudo) {
            // -n: never prompt for a password, fail instead
            $command = 'sudo -n '.$command;
        }

        return $this->connected(static function (SSH2 $ssh) use ($command): string {
            return $ssh->exec($command.' 2>&1') ?? '';
        });
    }

    /**
     * Run a command that may ask for the SSH user's password. When $prompt
     * shows up in the output the password is written to the command's stdin,
     * so it never appears in an argument list. Same failure handling as
     * {@see run()}; the host's sudo setting is not applied.
     */
    public function runAnswering(string $command, string $prompt): CommandResult
    {
        return $this->connected(function (SSH2 $ssh) use ($command, $prompt): string {
            $output = '';
            $answered = false;

            $ssh->exec($command.' 2>&1', function (string $chunk) use ($ssh, $prompt, &$output, &$answered): void {
                $output .= $chunk;

                if (! $answered && str_contains($output, $prompt)) {
                    $answered = true;
                    $ssh->write($this->password."\n", SSH2::CHANNEL_EXEC);
                }
            });

            return $output;
        });
    }

    /**
     * Log in, hand the connection to $work and turn whatever happens into a
     * {@see CommandResult}.
     *
     * @param  callable(SSH2): string  $work
     */
    private function connected(callable $work): CommandResult
    {
        if ($this->password === '') {
            return CommandResult::failure('No usable password is saved for '.$this->host.'. Enter it again in Settings → Edit host.');
        }

        $ssh = new SSH2($this->host, $this->port, $this->timeout);

        try {
            if (! $ssh->login($this->username, $this->password)) {
                return CommandResult::failure('SSH authentication failed for '.$this->username.'@'.$this->host);
            }

            $ssh->setTimeout(max($this->timeout, 15));

            $output = $work($ssh);
            $exitCode = $ssh->getExitStatus();

            return new CommandResult($exitCode ?? 0, $output);
        } catch (ServiceUnavailableException $e) {
            return CommandResult::failure('Cannot reach '.$this->host.': '.$e->getMessage());
        } catch (Throwable $e) {
            return CommandResult::failure($e->getMessage());
        }
    }
}
