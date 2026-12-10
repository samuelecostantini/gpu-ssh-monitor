<?php

namespace App\NativeComponents;

use App\Data\Gpu;
use App\Models\Host;
use App\Models\NotifiedGpu;
use App\Parsers\GpuListParser;
use App\Parsers\GpuStatsParser;
use App\Services\GpuNotifier;
use App\Ssh\Commands\GpuStatsCommand;
use App\Ssh\Commands\ListGpusCommand;
use App\Ssh\SshClient;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Native\Mobile\Edge\NativeComponent;
use Throwable;

/**
 * Notification settings: the master enable switch plus one subscription
 * switch per GPU the configured hosts' lact daemons report.
 *
 * Every host is listed (subscribed or not) with its current device GPU
 * list, fetched synchronously while rendering — one short SSH call per
 * host. A host that cannot be reached renders without GPU rows.
 */
class NotificationSettings extends NativeComponent
{
    public function render(): View
    {
        $hosts = Host::with('notifiedGpus')->orderBy('name')->get();

        $gpusByHost = [];

        foreach ($hosts as $host) {
            $gpusByHost[$host->id] = $this->deviceGpus($host);
        }

        return view('native.notification-settings', [
            'status' => app(GpuNotifier::class)->areEnabled(),
            'hosts' => $hosts,
            'gpusByHost' => $gpusByHost,
        ]);
    }

    public function toggleNotifications(GpuNotifier $notifier, bool $enabled): void
    {
        if ($enabled) {
            $notifier->requestPermission();
            $notifier->setBackgroundRefresh(true);
        } else {
            $notifier->cancelAll();
            $notifier->setBackgroundRefresh(false);
        }
    }

    public function setGpuSubscription(GpuNotifier $notifier, int $hostId, int $gpuIndex, bool $enabled): void
    {
        $host = Host::with('notifiedGpus')->find($hostId);

        if ($host === null) {
            return;
        }

        try {
            $client = SshClient::forHost($host);
            $listResult = (new ListGpusCommand)->execute($client);

            if (! $listResult->successful()) {
                Log::warning('Notification settings: list-gpus failed', [
                    'host' => $hostId,
                    'error' => $listResult->error ?? 'exit '.$listResult->exitCode,
                ]);

                return;
            }

            $gpu = collect((new GpuListParser)->parse($listResult->output))
                ->first(fn (Gpu $candidate) => $candidate->index === $gpuIndex);

            if ($gpu === null) {
                return;
            }

            $subscription = $host->notifiedGpus->firstWhere('pci_id', $gpu->pciId);

            if ($enabled && $subscription === null) {
                $subscription = NotifiedGpu::create([
                    'host_id' => $hostId,
                    'pci_id' => $gpu->pciId,
                    'gpu_name' => $gpu->name,
                    'notification_id' => NotifiedGpu::nextNotificationId(),
                ]);

                // Post one initial notification right away. If the stats
                // fetch fails the row stays and the next refresh cycle
                // picks it up.
                $statsResult = (new GpuStatsCommand($gpu->pciId))->execute($client);

                if ($statsResult->successful()) {
                    $notifier->upsert(
                        $subscription,
                        $gpu,
                        (new GpuStatsParser)->parse($statsResult->output),
                        $host,
                        now()->format('H:i:s'),
                    );
                }
            } elseif (! $enabled && $subscription !== null) {
                $notifier->cancel($subscription);
                $subscription->delete();
            }
        } catch (Throwable $e) {
            Log::warning('Notification settings: subscription update failed', [
                'host' => $hostId,
                'gpu' => $gpuIndex,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * The GPUs the lact daemon currently reports on one host. An
     * unreachable host — or one whose lact is not running — renders as
     * an empty list; the screen must never crash on SSH.
     *
     * @return list<Gpu>
     */
    private function deviceGpus(Host $host): array
    {
        try {
            $result = (new ListGpusCommand)->execute(SshClient::forHost($host));

            if (! $result->successful()) {
                Log::warning('Notification settings: list-gpus failed', [
                    'host' => $host->id,
                    'error' => $result->error ?? 'exit '.$result->exitCode,
                ]);

                return [];
            }

            return (new GpuListParser)->parse($result->output);
        } catch (Throwable $e) {
            Log::warning('Notification settings: list-gpus failed', [
                'host' => $host->id,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }
}
