<?php

namespace App\Services;

use App\Models\Host;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Controls the permanent GPU status notification.
 *
 * The notification belongs to a native Android foreground service
 * (`com.nativephp.mobile.gpumonitor`) that polls the host on its own, so it
 * stays live while this app is closed. PHP only switches it on and off and
 * hands it the host to watch.
 */
class GpuStatusNotification
{
    /**
     * Whether this build and platform have the native service.
     */
    public function isAvailable(): bool
    {
        return isset($this->call('GpuMonitor.Status')['enabled']);
    }

    public function isEnabled(): bool
    {
        return ($this->call('GpuMonitor.Status')['enabled'] ?? false) === true;
    }

    /**
     * Start watching the host. Android may first ask the user to allow
     * notifications; the service starts once they agree.
     *
     * @return bool whether notifications were already allowed
     */
    public function enable(Host $host): bool
    {
        // Debug builds trace bridge parameters to logcat, so the credentials
        // travel in an app-private file that the service deletes on reading
        // and only its path crosses the bridge.
        $handoff = storage_path('app/private/gpu-monitor-'.Str::random(16).'.json');
        File::ensureDirectoryExists(dirname($handoff));
        File::put($handoff, json_encode([
            'name' => $host->name,
            'host' => $host->host,
            'port' => $host->port,
            'user' => $host->user,
            'password' => $host->password,
            'useSudo' => $host->use_sudo,
        ], JSON_THROW_ON_ERROR));

        try {
            $result = $this->call('GpuMonitor.Start', ['handoff' => $handoff]);
        } finally {
            File::delete($handoff);
        }

        return ($result['permitted'] ?? false) === true;
    }

    public function disable(): void
    {
        $this->call('GpuMonitor.Stop');
    }

    /**
     * Pass changed connection details on to a running notification.
     */
    public function refresh(Host $host): void
    {
        if ($this->isEnabled()) {
            $this->enable($host);
        }
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    protected function call(string $function, array $parameters = []): array
    {
        if (! function_exists('nativephp_call')) {
            return [];
        }

        $result = json_decode(
            (string) nativephp_call($function, json_encode($parameters, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT)),
            true,
        );

        return is_array($result) ? $result : [];
    }
}
