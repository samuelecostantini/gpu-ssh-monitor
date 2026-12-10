<?php

namespace App\Services;

use App\Data\Gpu;
use App\Data\GpuStats;
use App\Models\Host;
use App\Models\NotifiedGpu;

/**
 * Builds the notification payloads for subscribed GPUs and hands them to the
 * native Notifications.* bridge functions. Pure formatting lives here so it
 * is unit-testable without a device; callers fetch the stats over SSH.
 */
class GpuNotifier
{
    /**
     * The collapsed line: VRAM occupied, hottest sensor, fan speed.
     * Every segment is optional — a driver that reports nothing simply
     * leaves its part out.
     */
    public function collapsedText(GpuStats $stats): string
    {
        $segments = [];

        if ($stats->vramUsedMiB !== null && $stats->vramTotalMiB !== null) {
            $segments[] = $this->gib($stats->vramUsedMiB).'/'.$this->gib($stats->vramTotalMiB).' GiB';
        }

        $maxTemp = $stats->temperatures === [] ? null : max($stats->temperatures);

        if ($maxTemp !== null) {
            $segments[] = $maxTemp.' °C';
        }

        if ($stats->fanSpeedPercent !== null) {
            $segments[] = 'Fan '.number_format($stats->fanSpeedPercent, 0, '.', '').' %';
        }

        return implode(' · ', $segments);
    }

    /**
     * The pull-down expansion: every stat lact reported, one per line.
     */
    public function expandedText(GpuStats $stats, string $updatedAt): string
    {
        $lines = [];

        foreach ($stats->temperatures as $sensor => $temp) {
            $lines[] = $sensor.': '.$temp.' °C';
        }

        if ($stats->gpuClockMhz !== null) {
            $lines[] = 'GPU clock: '.$stats->gpuClockMhz.' MHz';
        }

        if ($stats->vramClockMhz !== null) {
            $lines[] = 'VRAM clock: '.$stats->vramClockMhz.' MHz';
        }

        if ($stats->gpuVoltageMv !== null) {
            $lines[] = 'Voltage: '.$stats->gpuVoltageMv.' mV';
        }

        if ($stats->powerUsageW !== null) {
            $power = 'Power: '.$this->watts($stats->powerUsageW);

            if ($stats->powerCapW !== null) {
                $power .= ' / '.$this->watts($stats->powerCapW).' cap';
            }

            $lines[] = $power;
        }

        foreach ($stats->powerSensors as $sensor => $watts) {
            $lines[] = $sensor.': '.$this->watts($watts);
        }

        if ($stats->throttling !== null) {
            $lines[] = 'Throttling: '.$stats->throttling;
        }

        if ($stats->fanSpeedPercent !== null) {
            $lines[] = 'Fan: '.number_format($stats->fanSpeedPercent, 0, '.', '').' %';
        }

        if ($stats->fanSpeedRpm !== null) {
            $lines[] = 'Fan speed: '.$stats->fanSpeedRpm.' RPM';
        }

        if ($stats->fanControlMode !== null) {
            $lines[] = 'Fan control: '.$stats->fanControlMode;
        }

        if ($updatedAt !== '') {
            $lines[] = 'Updated '.$updatedAt;
        }

        return implode("\n", $lines);
    }

    /**
     * Post or refresh the persistent notification for one subscription.
     */
    public function upsert(NotifiedGpu $notifiedGpu, Gpu $gpu, GpuStats $stats, Host $host, string $updatedAt = ''): void
    {
        $payload = [
            'id' => $notifiedGpu->notification_id,
            'title' => $gpu->name.' — '.$host->name,
            'subtitle' => $this->collapsedText($stats),
            'text' => $this->collapsedText($stats),
            'expandedText' => $this->expandedText($stats, $updatedAt),
            'ongoing' => true,
        ];

        if (function_exists('nativephp_call')) {
            nativephp_call('Notifications.Upsert', json_encode($payload));
        }
    }

    /**
     * Dismiss one subscription's notification.
     */
    public function cancel(NotifiedGpu $notifiedGpu): void
    {
        if (function_exists('nativephp_call')) {
            nativephp_call('Notifications.Cancel', json_encode(['id' => $notifiedGpu->notification_id]));
        }
    }

    /**
     * Dismiss every notification the app posted (master switch off).
     */
    public function cancelAll(): void
    {
        if (function_exists('nativephp_call')) {
            nativephp_call('Notifications.CancelAll', json_encode([]));
        }
    }

    /**
     * Ask Android for the POST_NOTIFICATIONS runtime permission.
     */
    public function requestPermission(): void
    {
        if (function_exists('nativephp_call')) {
            nativephp_call('Notifications.RequestPermission', json_encode([]));
        }
    }

    /**
     * Arm or disarm the background refresh alarm (the master toggle).
     */
    public function setBackgroundRefresh(bool $enabled): void
    {
        if (function_exists('nativephp_call')) {
            nativephp_call('Notifications.SetBackgroundRefresh', json_encode(['enabled' => $enabled]));
        }
    }

    /**
     * Whether notifications are currently allowed: the runtime permission is
     * granted, the app's notifications are enabled, AND the user's master
     * toggle is on (armed). Callers must treat a false here as "do no SSH
     * work, post nothing" — master-off has to survive every poll and alarm
     * cycle, not just the one that turned it off.
     *
     * @return array{enabled: bool, armed: bool, permissionGranted: bool}
     */
    public function areEnabled(): array
    {
        if (! function_exists('nativephp_call')) {
            return ['enabled' => false, 'armed' => false, 'permissionGranted' => false];
        }

        $response = nativephp_call('Notifications.AreEnabled', json_encode([]));

        if ($response === null) {
            return ['enabled' => false, 'armed' => false, 'permissionGranted' => false];
        }

        /** @var array{enabled?: bool, armed?: bool, permissionGranted?: bool} $decoded */
        $decoded = json_decode($response, true) ?? [];

        $enabled = (bool) ($decoded['enabled'] ?? $decoded['data']['enabled'] ?? false);
        $armed = (bool) ($decoded['armed'] ?? $decoded['data']['armed'] ?? false);
        $permissionGranted = (bool) ($decoded['permissionGranted'] ?? $decoded['data']['permissionGranted'] ?? false);

        return ['enabled' => $enabled, 'armed' => $armed, 'permissionGranted' => $permissionGranted];
    }

    /** MiB to GiB with one decimal: 8589 == "8.4". */
    private function gib(int $mib): string
    {
        return number_format($mib / 1024, 1);
    }

    /** Watts without trailing .0: 320.0 == "320", 12.5 stays "12.5". */
    private function watts(float $watts): string
    {
        return rtrim(rtrim(number_format($watts, 1, '.', ''), '0'), '.');
    }
}
