<?php

namespace App\NativeComponents\Concerns;

use App\Data\LabSnapshot;
use App\Models\Host;
use App\Parsers\LabSnapshotParser;
use App\Ssh\Commands\LabSnapshotCommand;
use App\Ssh\SshClient;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Keeps a {@see LabSnapshot} of the lab machine fresh without blocking the
 * render loop. The last good snapshot stays on screen when a poll fails.
 */
trait PollsLabSnapshot
{
    public ?LabSnapshot $snapshot = null;

    public ?string $fetchError = null;

    public ?string $lastUpdated = null;

    /** Unix time the running poll started, 0 when none runs. */
    public int $fetchStartedAt = 0;

    /**
     * Called with every new snapshot, after the properties are updated.
     */
    protected function snapshotReceived(LabSnapshot $snapshot): void
    {
        //
    }

    protected function snapshotFailed(): void
    {
        //
    }

    protected function fetchSnapshot(Host $host): void
    {
        // A finished poll is dropped when another screen covers this one, so
        // "in flight" must expire or the screen would never refresh again.
        if (time() - $this->fetchStartedAt < 12) {
            return;
        }

        $this->fetchStartedAt = time();

        $client = SshClient::forHost($host);

        $this->async(static function () use ($client): array {
            $result = (new LabSnapshotCommand)->execute($client);

            if ($result->error !== null) {
                throw new RuntimeException($result->error);
            }

            // Parsed here because the raw output holds API keys. Async
            // results come back as JSON-normalized arrays.
            return (new LabSnapshotParser)->parse($result->output)->toArray();
        })
            ->timeout(30)
            ->finished(function (array $payload): void {
                $this->fetchStartedAt = 0;
                $this->fetchError = null;
                $this->snapshot = LabSnapshot::fromArray($payload);
                $this->lastUpdated = now()->format('H:i:s');
                $this->snapshotReceived($this->snapshot);
            })
            ->failed(function (\Throwable $e): void {
                Log::warning('Lab snapshot failed', ['error' => $e->getMessage()]);

                $this->fetchStartedAt = 0;
                $this->fetchError = $e->getMessage();
                $this->snapshotFailed();
            });
    }

    /**
     * Append a sample to a rolling history.
     *
     * @param  list<array{t: int, v: float}>  $history
     * @return list<array{t: int, v: float}>
     */
    protected function withSample(array $history, int|float|null $value, int $limit = 40): array
    {
        if ($value !== null) {
            $history[] = ['t' => time(), 'v' => (float) $value];
        }

        return array_slice($history, -$limit);
    }
}
