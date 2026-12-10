<?php

namespace App\NativeComponents;

use App\Models\Host;
use App\Services\GpuNotifier;
use App\Services\GpuSubscriptionSync;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Native\Mobile\Attributes\Poll;
use Native\Mobile\Edge\NativeComponent;

/**
 * The home screen: the list of configured SSH hosts.
 */
class Hosts extends NativeComponent
{
    #[Poll(20000)]
    public function refreshNotifications(GpuNotifier $notifier, GpuSubscriptionSync $sync): void
    {
        $status = $notifier->areEnabled();
        if (! $status['enabled'] || ! $status['armed']) {
            return;
        }

        foreach (Host::with('notifiedGpus')->whereHas('notifiedGpus')->get() as $host) {
            try {
                $sync->syncHost($host, $host->notifiedGpus);
            } catch (\Throwable $e) {
                Log::warning('Notification refresh: host failed', [
                    'host' => $host->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function editHost(int $id): void
    {
        $this->navigate('/hosts/'.$id);
    }

    public function remove(int $id, GpuNotifier $notifier): void
    {
        $host = Host::with('notifiedGpus')->find($id);
        if ($host) {
            foreach ($host->notifiedGpus as $subscription) {
                $notifier->cancel($subscription);
            }
        }
        Host::whereKey($id)->delete();
    }

    public function render(): View
    {
        return view('native.hosts', [
            'hosts' => Host::orderBy('name')->get(),
        ]);
    }
}
