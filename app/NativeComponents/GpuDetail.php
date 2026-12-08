<?php

namespace App\NativeComponents;

use App\Data\GpuInfo;
use App\Data\GpuStats;
use App\Models\Host;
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
    public ?int $hostId = null;

    public string $gpuId = '0';

    public bool $infoLoading = false;

    public ?string $infoError = null;

    public ?GpuInfo $info = null;

    public ?GpuStats $stats = null;

    public ?string $statsError = null;

    public ?string $lastUpdated = null;

    public bool $statsInFlight = false;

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
    public function refresh(): void
    {
        $this->fetchStats();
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

    private function fetchStats(): void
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
            ->finished(function (array $payload): void {
                $this->stats = GpuStats::fromArray($payload);
                $this->statsError = null;
                $this->lastUpdated = now()->format('H:i:s');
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

    public function render(): View
    {
        return view('native.gpu-detail');
    }
}
