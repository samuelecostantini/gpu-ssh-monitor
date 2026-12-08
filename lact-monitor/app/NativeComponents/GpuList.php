<?php

namespace App\NativeComponents;

use App\Data\Gpu;
use App\Models\Host;
use App\Parsers\GpuListParser;
use App\Ssh\Commands\ListGpusCommand;
use App\Ssh\SshClient;
use Illuminate\View\View;
use Native\Mobile\Edge\NativeComponent;
use RuntimeException;

/**
 * The GPUs reported by the lact daemon on one host.
 */
class GpuList extends NativeComponent
{
    public ?int $hostId = null;

    public string $hostName = '';

    public bool $loading = false;

    public ?string $error = null;

    /** @var list<Gpu> */
    public array $gpus = [];

    public function mount(?string $id = null): void
    {
        $this->hostId = is_numeric($id) ? (int) $id : null;

        $this->fetchGpus();
    }

    public function retry(): void
    {
        $this->fetchGpus();
    }

    private function fetchGpus(): void
    {
        $host = $this->hostId !== null ? Host::find($this->hostId) : null;

        if ($host === null) {
            $this->loading = false;
            $this->error = 'Host not found.';

            return;
        }

        $this->hostName = $host->name;
        $this->loading = true;
        $this->error = null;

        $client = SshClient::forHost($host);

        $this->async(static function () use ($client): array {
            $result = (new ListGpusCommand)->execute($client);

            if (! $result->successful()) {
                throw new RuntimeException($result->error ?? 'lact cli list-gpus failed (exit '.$result->exitCode.'): '.$result->trimmedOutput());
            }

            // Async results survive the trip back as JSON-normalized arrays,
            // so hand back plain data and rebuild the DTOs in finished().
            return array_map(
                static fn (Gpu $gpu) => $gpu->toArray(),
                (new GpuListParser)->parse($result->output),
            );
        })
            ->timeout(30)
            ->finished(function (array $gpus): void {
                $this->gpus = array_map(Gpu::fromArray(...), $gpus);
                $this->loading = false;
            })
            ->failed(function (\Throwable $e): void {
                $this->error = $e->getMessage();
                $this->loading = false;
            });
    }

    public function render(): View
    {
        return view('native.gpu-list');
    }
}
