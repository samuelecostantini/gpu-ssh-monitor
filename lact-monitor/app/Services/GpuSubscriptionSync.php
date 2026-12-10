<?php

namespace App\Services;

use App\Models\Host;
use App\Models\NotifiedGpu;
use App\Parsers\GpuListParser;
use App\Parsers\GpuStatsParser;
use App\Ssh\Commands\GpuStatsCommand;
use App\Ssh\Commands\ListGpusCommand;
use App\Ssh\SshClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class GpuSubscriptionSync
{
    public function __construct(private readonly GpuNotifier $notifier) {}

    /**
     * Refresh every subscription of one host. A host that cannot be reached
     * keeps its last-good notifications: log and move on.
     *
     * @param  Collection<int, NotifiedGpu>  $subscriptions
     */
    public function syncHost(Host $host, Collection $subscriptions): void
    {
        $client = SshClient::forHost($host);

        $listResult = (new ListGpusCommand)->execute($client);

        if (! $listResult->successful()) {
            Log::warning('Notification refresh: list-gpus failed', [
                'host' => $host->id,
                'error' => $listResult->error ?? 'exit '.$listResult->exitCode,
            ]);

            return;
        }

        $presentGpus = collect((new GpuListParser)->parse($listResult->output))->keyBy('pciId');

        foreach ($subscriptions as $subscription) {
            $gpu = $presentGpus->get($subscription->pci_id);

            if ($gpu === null) {
                // The GPU is gone (removed, or the daemon lost it): dismiss
                // its notification and drop the subscription row.
                $this->notifier->cancel($subscription);
                $subscription->delete();

                continue;
            }

            try {
                $statsResult = (new GpuStatsCommand($gpu->pciId))->execute($client);

                if (! $statsResult->successful()) {
                    throw new RuntimeException($statsResult->error ?? 'stats failed (exit '.$statsResult->exitCode.')');
                }

                $this->notifier->upsert(
                    $subscription,
                    $gpu,
                    (new GpuStatsParser)->parse($statsResult->output),
                    $host,
                    now()->format('H:i:s'),
                );
            } catch (Throwable $e) {
                // Keep the last-good notification for this GPU; the next
                // cycle retries.
                Log::warning('Notification refresh: stats failed', [
                    'host' => $host->id,
                    'gpu' => $subscription->pci_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
