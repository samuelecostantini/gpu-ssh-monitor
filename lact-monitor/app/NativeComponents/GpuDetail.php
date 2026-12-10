<?php

namespace App\NativeComponents;

use App\Data\Gpu;
use App\Data\GpuInfo;
use App\Data\GpuStats;
use App\Models\Host;
use App\Models\NotifiedGpu;
use App\Parsers\GpuInfoParser;
use App\Parsers\GpuStatsParser;
use App\Ssh\Commands\GpuInfoCommand;
use App\Ssh\Commands\GpuStatsCommand;
use App\Ssh\SshClient;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Native\Mobile\Attributes\Poll;
use Native\Mobile\Edge\NativeComponent;
use RuntimeException;

/**
 * Live stats and detailed info for one GPU, refreshing every few seconds.
 *
 * The GPU is addressed by its index in `lact cli list-gpus` output.
 */
class GpuDetail extends NativeComponent
{
    /** How many samples each rolling chart keeps. */
    public const HISTORY_LIMIT = 24;

    public ?int $hostId = null;

    public string $gpuId = '0';

    public bool $infoLoading = false;

    public ?string $infoError = null;

    public ?GpuInfo $info = null;

    public ?GpuStats $stats = null;

    public ?string $statsError = null;

    public ?string $lastUpdated = null;

    public bool $statsInFlight = false;

    /**
     * Sensor name => rolling temperature samples.
     *
     * @var array<string, array<int, array{t: int, v: float}>>
     */
    public array $tempHistory = [];

    /**
     * Rolling power-usage samples.
     *
     * @var array<int, array{t: int, v: float}>
     */
    public array $powerHistory = [];

    public function mount(?string $id = null, ?string $gpuId = null): void
    {
        $this->hostId = is_numeric($id) ? (int) $id : null;
        $this->gpuId = $gpuId ?? '0';

        $this->fetchInfo();
    }

    /**
     * Re-poll the live stats. Dispatches background work, so the render
     * loop is never blocked by SSH latency.
     */
    #[Poll(3000)]
    public function refresh(GpuNotifier $notifier): void
    {
        $this->fetchStats($notifier);
    }

    public function retryInfo(): void
    {
        $this->fetchInfo();
    }

    private function fetchInfo(): void
    {
        $host = $this->hostId !== null ? Host::find($this->hostId) : null;

        if ($host === null) {
            $this->infoLoading = false;
            $this->infoError = 'Host not found.';

            return;
        }

        $this->infoLoading = true;
        $this->infoError = null;
        $this->info = null;

        $client = SshClient::forHost($host);
        $gpuId = $this->gpuId;

        $this->async(static function () use ($client, $gpuId): array {
            $result = (new GpuInfoCommand($gpuId))->execute($client);

            if (! $result->successful()) {
                throw new RuntimeException($result->error ?? 'lact cli info failed (exit '.$result->exitCode.'): '.$result->trimmedOutput());
            }

            return (new GpuInfoParser)->parse($result->output)->toArray();
        })
            ->timeout(30)
            ->finished(function (array $payload): void {
                $this->info = GpuInfo::fromArray($payload);
                $this->infoLoading = false;
            })
            ->failed(function (\Throwable $e): void {
                $this->infoError = $e->getMessage();
                $this->infoLoading = false;
            });
    }

    private function fetchStats(GpuNotifier $notifier): void
    {
        if ($this->statsInFlight) {
            return;
        }

        $host = $this->hostId !== null ? Host::find($this->hostId) : null;

        if ($host === null) {
            return;
        }

        $this->statsInFlight = true;

        $client = SshClient::forHost($host);
        $gpuId = $this->gpuId;

        $this->async(static function () use ($client, $gpuId): array {
            $result = (new GpuStatsCommand($gpuId))->execute($client);

            if (! $result->successful()) {
                throw new RuntimeException($result->error ?? 'lact cli stats failed (exit '.$result->exitCode.'): '.$result->trimmedOutput());
            }

            return (new GpuStatsParser)->parse($result->output)->toArray();
        })
            ->timeout(30)
            ->finished(function (array $payload) use ($notifier): void {
                $this->stats = GpuStats::fromArray($payload);
                $this->recordSample();
                $this->statsError = null;
                $this->lastUpdated = now()->format('H:i:s');

                // Piggyback upsert for notifications: while this screen is
                // open, keep the subscribed notification as fresh as the
                // stats on it (3 s instead of the 20 s home poll).
                try {
                    if ($this->info?->gpuId !== null) {
                        // Find the NotifiedGpu row for this screen's host + that pci_id
                        $subscription = NotifiedGpu::where('host_id', $this->hostId)
                            ->where('pci_id', $this->info->gpuId)
                            ->first();

                        if ($subscription) {
                            $status = $notifier->areEnabled();
                            if ($status['enabled'] && $status['armed']) {
                                // The screen addresses the GPU by its list index;
                                // the info header carries the PCI id.
                                $gpu = new Gpu(
                                    (int) $this->gpuId,
                                    $this->info->gpuId,
                                    $subscription->gpu_name,
                                );

                                $notifier->upsert($subscription, $gpu, $this->stats, Host::find($this->hostId), $this->lastUpdated ?? '');
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('Notification upsert failed in GPU detail screen', [
                        'host' => $this->hostId,
                        'gpu' => $this->info?->gpuId,
                        'error' => $e->getMessage(),
                    ]);
                }

                $this->statsInFlight = false;
            })
            ->failed(function (\Throwable $e): void {
                // Keep the last good stats on screen; only surface the error
                // once, so a flaky link doesn't flicker the whole view.
                Log::warning('GPU stats fetch failed', ['host' => $this->hostId, 'gpu' => $this->gpuId, 'error' => $e->getMessage()]);
                $this->statsError ??= $e->getMessage();
                $this->statsInFlight = false;
            });
    }

    /**
     * Append the current stats to the rolling histories that feed the charts.
     * Called after every successful stats fetch. Each sample is stamped with
     * its wall-clock time so the trend chart can place it on a time axis.
     */
    public function recordSample(): void
    {
        if ($this->stats === null) {
            return;
        }

        $timestamp = now()->getTimestamp();

        foreach ($this->stats->temperatures as $sensor => $temp) {
            $this->tempHistory[$sensor][] = ['t' => $timestamp, 'v' => (float) $temp];
            $this->tempHistory[$sensor] = array_slice($this->tempHistory[$sensor], -self::HISTORY_LIMIT);
        }

        if ($this->stats->powerUsageW !== null) {
            $this->powerHistory[] = ['t' => $timestamp, 'v' => $this->stats->powerUsageW];
            $this->powerHistory = array_slice($this->powerHistory, -self::HISTORY_LIMIT);
        }
    }

    public function render(): View
    {
        return view('native.gpu-detail');
    }
}
