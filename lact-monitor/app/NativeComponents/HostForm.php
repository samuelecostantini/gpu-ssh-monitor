<?php

namespace App\NativeComponents;

use App\Models\Host;
use App\Services\GpuNotifier;
use App\Ssh\Commands\CheckLactInstalledCommand;
use App\Ssh\SshClient;
use Illuminate\View\View;
use Native\Mobile\Edge\NativeComponent;

/**
 * Add or edit an SSH host. Mounted at /hosts/new (empty) and
 * /hosts/{id} (prefilled from the database).
 */
class HostForm extends NativeComponent
{
    public string $name = '';

    public string $host = '';

    public string $port = '22';

    public string $user = '';

    public string $password = '';

    public bool $useSudo = false;

    public ?int $hostId = null;

    public ?string $error = null;

    public bool $testing = false;

    public ?string $testResult = null;

    /** @var 'ok'|'warn'|'error'|null */
    public ?string $testResultKind = null;

    public function mount(?string $id = null): void
    {
        if ($id === null || ! is_numeric($id)) {
            return;
        }

        $host = Host::find((int) $id);

        if ($host === null) {
            $this->error = 'Host not found.';

            return;
        }

        $this->hostId = $host->id;
        $this->name = $host->name;
        $this->host = $host->host;
        $this->port = (string) $host->port;
        $this->user = $host->user;
        $this->password = $host->password;
        $this->useSudo = $host->use_sudo;
    }

    public function save(): void
    {
        $this->error = $this->validateForm();

        if ($this->error !== null) {
            return;
        }

        $attributes = [
            'name' => trim($this->name),
            'host' => trim($this->host),
            'port' => (int) $this->port,
            'user' => trim($this->user),
            'use_sudo' => $this->useSudo,
        ];

        if (trim($this->password) !== '') {
            $attributes['password'] = $this->password;
        }

        if ($this->hostId !== null) {
            // Fill + save on the model instance so the encrypted password
            // cast is applied — a query-builder update() would store it raw.
            Host::whereKey($this->hostId)->firstOrFail()->fill($attributes)->save();
        } else {
            if (! isset($attributes['password'])) {
                $this->error = 'Password is required.';

                return;
            }

            Host::create($attributes);
        }

        $this->back();
    }

    public function delete(GpuNotifier $notifier): void
    {
        if ($this->hostId !== null) {
            $host = Host::find($this->hostId);
            if ($host) {
                foreach ($host->notifiedGpus as $subscription) {
                    $notifier->cancel($subscription);
                }
                Host::whereKey($this->hostId)->delete();
            }
        }

        $this->back();
    }

    /**
     * SSH to the host as currently filled in and check that lact is
     * installed, without saving anything.
     */
    public function testConnection(): void
    {
        $this->error = $this->validateForm();

        if ($this->error !== null) {
            return;
        }

        $this->testing = true;
        $this->testResult = null;
        $this->testResultKind = null;

        $client = new SshClient(
            host: trim($this->host),
            port: (int) $this->port,
            username: trim($this->user),
            password: $this->password,
            useSudo: $this->useSudo,
            timeout: 8,
        );
        $check = new CheckLactInstalledCommand;

        $this->async(static function () use ($client, $check): array {
            $result = $check->execute($client);

            return [
                'ok' => $result->successful(),
                'error' => $result->error,
                'installed' => $check->isInstalled($result),
            ];
        })
            ->timeout(30)
            ->finished(function (array $payload): void {
                $this->testing = false;

                if (! $payload['ok']) {
                    $this->testResultKind = 'error';
                    $this->testResult = $payload['error'] ?? 'Connection failed.';
                } elseif ($payload['installed']) {
                    $this->testResultKind = 'ok';
                    $this->testResult = 'Connected — lact is installed.';
                } else {
                    $this->testResultKind = 'warn';
                    $this->testResult = 'Connected, but the lact CLI was not found on this host.';
                }
            })
            ->failed(function (\Throwable $e): void {
                $this->testing = false;
                $this->testResultKind = 'error';
                $this->testResult = 'Connection failed: '.$e->getMessage();
            });
    }

    private function validateForm(): ?string
    {
        if (trim($this->name) === '') {
            return 'Name is required.';
        }

        $host = trim($this->host);

        if ($host === '' || (! filter_var($host, FILTER_VALIDATE_IP) && ! preg_match('/^[a-zA-Z0-9.\-]+$/', $host))) {
            return 'Enter a valid IP address or hostname (the Tailscale name or IP works).';
        }

        if (trim($this->user) === '') {
            return 'Username is required.';
        }

        $port = (int) $this->port;

        if ($port < 1 || $port > 65535) {
            return 'Port must be between 1 and 65535.';
        }

        return null;
    }

    public function render(): View
    {
        return view('native.host-form');
    }
}
