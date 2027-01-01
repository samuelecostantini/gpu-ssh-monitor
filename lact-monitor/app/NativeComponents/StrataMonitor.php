<?php

namespace App\NativeComponents;

use App\Data\LabSnapshot;
use App\Models\Host;
use App\NativeComponents\Concerns\PollsLabSnapshot;
use Illuminate\View\View;
use Native\Mobile\Attributes\Poll;
use Native\Mobile\Edge\NativeComponent;

/**
 * Strata in detail: speed and GPU temperature over time, what every slot
 * is doing, and the newest finished requests.
 */
class StrataMonitor extends NativeComponent
{
    use PollsLabSnapshot;

    public ?int $hostId = null;

    /** @var list<array{t: int, v: float}> */
    public array $speedHistory = [];

    /** @var array<string, list<array{t: int, v: float}>> sensor => samples */
    public array $tempHistory = [];

    public function mount(?string $id = null): void
    {
        $this->hostId = is_numeric($id) ? (int) $id : null;
        $this->refresh();
    }

    public function onResume(): void
    {
        $this->fetchStartedAt = 0;
        $this->refresh();
    }

    #[Poll(3000)]
    public function refresh(): void
    {
        $host = Host::find($this->hostId);

        if ($host === null) {
            $this->fetchError = 'Host not found.';

            return;
        }

        $this->fetchSnapshot($host);
    }

    protected function snapshotReceived(LabSnapshot $snapshot): void
    {
        $this->speedHistory = $this->withSample($this->speedHistory, $snapshot->strata->tokensPerSecond ?? 0);

        foreach (array_slice($snapshot->primaryStats()?->orderedTemperatures() ?? [], 0, 3) as $sensor => $celsius) {
            $this->tempHistory[$sensor] = $this->withSample($this->tempHistory[$sensor] ?? [], $celsius);
        }
    }

    public function render(): View
    {
        return view('native.strata-monitor');
    }
}
