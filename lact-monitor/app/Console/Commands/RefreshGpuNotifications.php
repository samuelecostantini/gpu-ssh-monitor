<?php

namespace App\Console\Commands;

use App\Models\NotifiedGpu;
use App\Services\GpuNotifier;
use App\Services\GpuSubscriptionSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Refreshes every subscribed GPU's persistent notification, run headless from
 * the alarm receiver (`GpuNotificationReceiver`) with no screen alive.
 *
 * Skips entirely unless notifications are allowed AND the master toggle is
 * armed — master-off must never re-post, even if an alarm slipped through
 * before the toggle was switched off.
 */
#[Signature('gpu:refresh-notifications')]
#[Description('Refresh the persistent GPU monitoring notifications for subscribed GPUs')]
class RefreshGpuNotifications extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(GpuNotifier $notifier, GpuSubscriptionSync $sync): int
    {
        $status = $notifier->areEnabled();

        if (! $status['enabled'] || ! $status['armed']) {
            return self::SUCCESS;
        }

        $subscriptions = NotifiedGpu::with('host')->get()->groupBy('host_id');

        foreach ($subscriptions as $hostId => $hostSubscriptions) {
            $host = $hostSubscriptions->first()->host;

            if ($host === null) {
                // Cascade delete should have removed these; drop orphans.
                NotifiedGpu::whereIn('id', $hostSubscriptions->pluck('id'))->delete();

                continue;
            }

            try {
                $sync->syncHost($host, $hostSubscriptions);
            } catch (Throwable $e) {
                Log::warning('Notification refresh: host failed', [
                    'host' => $hostId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return self::SUCCESS;
    }
}
