<?php

namespace App\NativeComponents;

use App\Data\LabActions;
use App\Data\LabSnapshot;
use App\Data\StrataPreset;
use App\Data\StrataStatus;
use App\Models\CustomCommand;
use App\Models\Host;
use App\NativeComponents\Concerns\PollsLabSnapshot;
use App\Parsers\ActionLogParser;
use App\Services\GpuStatusNotification;
use App\Ssh\Commands\PowerOffCommand;
use App\Ssh\Commands\RemoteCommand;
use App\Ssh\Commands\RunActionCommand;
use App\Ssh\Commands\RunTmuxCommand;
use App\Ssh\Commands\TailActionLogCommand;
use App\Ssh\SshClient;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Native\Mobile\Attributes\Poll;
use Native\Mobile\Edge\NativeComponent;

/**
 * The home screen: one lab host behind a Monitor | Actions | Settings pager.
 *
 * Monitor shows the inference server, the GPU and the system, refreshed
 * every few seconds. Actions launches Strata presets, starts services and
 * powers the machine off. Commands run detached on the host and stream
 * their log file into a full-screen terminal modal, so closing the modal
 * (or the app) never stops them.
 */
class Dashboard extends NativeComponent
{
    use PollsLabSnapshot;

    public const TAB_MONITOR = 0;

    public const TAB_ACTIONS = 1;

    public const TAB_SETTINGS = 2;

    /** Bytes of action output kept before the buffer is truncated. */
    public const OUTPUT_LIMIT = 131072;

    /** Lines the terminal modal renders (the newest ones). */
    public const LINE_LIMIT = 400;

    /** Tail polls that may fail in a row before the run counts as lost. */
    public const TAIL_FAILURE_LIMIT = 5;

    public ?int $hostId = null;

    public string $hostName = '';

    public string $hostEndpoint = '';

    public bool $noHost = false;

    public int $tab = self::TAB_MONITOR;

    /** @var list<array{t: int, v: float}> */
    public array $gpuTempHistory = [];

    /** @var list<array{t: int, v: float}> */
    public array $speedHistory = [];

    /** Name of the Strata preset picked on the Actions tab. */
    public string $selectedPreset = '';

    /** What the confirmation sheet asks about: 'launch' | 'stop' | 'poweroff' | 'forget', '' when closed. */
    public string $confirming = '';

    /** '' | 'requested' | 'accepted' | 'off' */
    public string $powerState = '';

    public ?string $powerError = null;

    public bool $notificationAvailable = false;

    public bool $notificationEnabled = false;

    /** The action whose terminal modal is open, or null. */
    public ?array $action = null;

    /** @var list<CustomCommand> User-defined one-off commands offered by the Actions tab. */
    public array $customCommands = [];

    /** Whether the add-custom-command modal is open. */
    public bool $addingCommand = false;

    public string $commandName = '';

    public string $commandText = '';

    public ?string $commandError = null;

    /** 'running' | 'finished' | 'failed' | 'lost' */
    public string $actionStatus = '';

    public int $actionExitCode = 0;

    public string $actionOutput = '';

    /** Bytes of the remote log already consumed. */
    public int $actionOffset = 0;

    /** Bumped on every tail poll: retriggers the terminal's auto-scroll. */
    public int $actionUpdate = 0;

    public ?string $actionError = null;

    /** Unix time the running tail poll started, 0 when none runs. */
    public int $actionPollStartedAt = 0;

    /** Tail polls that failed in a row. */
    public int $actionFailures = 0;

    public string $actionLogPath = '';

    public function mount(): void
    {
        $this->customCommands = CustomCommand::orderBy('id')->get()->all();
        $this->syncNotificationState();
        $this->refresh();
    }

    /**
     * Back from another screen: polls that finished meanwhile were dropped,
     * and the host or the notification may have changed.
     */
    public function onResume(): void
    {
        $this->fetchStartedAt = 0;
        $this->actionPollStartedAt = 0;
        $this->syncNotificationState();
        $this->refresh();
    }

    public function setTab(int $page): void
    {
        $this->tab = $page;

        if ($page === self::TAB_SETTINGS) {
            $this->syncNotificationState();
        }
    }

    #[Poll(3000)]
    public function refresh(): void
    {
        $host = $this->host();

        if ($host !== null) {
            $this->fetchSnapshot($host);
        }
    }

    /**
     * The monitored host, syncing the labels the screen shows for it.
     */
    private function host(): ?Host
    {
        $host = Host::orderBy('id')->first();

        $this->noHost = $host === null;
        $this->hostId = $host?->id;
        $this->hostName = $host?->name ?? '';
        $this->hostEndpoint = $host?->endpointLabel() ?? '';

        return $host;
    }

    protected function snapshotReceived(LabSnapshot $snapshot): void
    {
        $this->gpuTempHistory = $this->withSample($this->gpuTempHistory, $snapshot->primaryStats()?->hottest());
        $this->speedHistory = $this->withSample($this->speedHistory, $snapshot->strata->tokensPerSecond ?? 0);

        // The machine still answers for a few seconds while it shuts down;
        // only an answer after it went silent means it is back.
        if ($this->powerState === 'off') {
            $this->powerState = '';
        }

        // The user may have answered the permission prompt meanwhile, or
        // turned the notification off from the shade.
        if ($this->tab === self::TAB_SETTINGS) {
            $this->syncNotificationState();
        }

        if ($this->selectedPreset() === null) {
            $this->selectedPreset = $this->runningPreset()?->name ?? $snapshot->presets[0]->name ?? '';
        }
    }

    protected function snapshotFailed(): void
    {
        if ($this->powerState === 'accepted') {
            $this->powerState = 'off';
        }
    }

    public function strata(): StrataStatus
    {
        return $this->snapshot?->strata ?? new StrataStatus;
    }

    public function runningPreset(): ?StrataPreset
    {
        $strata = $this->strata();

        foreach ($strata->isUp() ? $this->snapshot->presets : [] as $preset) {
            if ($preset->slug() === $strata->launch) {
                return $preset;
            }
        }

        return null;
    }

    public function selectedPreset(): ?StrataPreset
    {
        foreach ($this->snapshot?->presets ?? [] as $preset) {
            if ($preset->name === $this->selectedPreset) {
                return $preset;
            }
        }

        return null;
    }

    public function selectPreset(int $index): void
    {
        $this->selectedPreset = $this->snapshot?->presets[$index]->name ?? $this->selectedPreset;
    }

    /**
     * Launch the picked preset, asking first when that replaces a model
     * that is already up.
     */
    public function launchStrata(): void
    {
        if ($this->selectedPreset() === null) {
            return;
        }

        if ($this->strata()->isUp()) {
            $this->confirming = 'launch';

            return;
        }

        $this->startStrata(replace: false);
    }

    private function startStrata(bool $replace): void
    {
        $preset = $this->selectedPreset();

        if ($preset !== null) {
            $this->runAction('Strata · '.$preset->name, LabActions::launchStrata($preset->name, $replace));
        }
    }

    public function startOpenCode(): void
    {
        $this->runAction('OpenCode service', LabActions::startOpenCode());
    }

    public function startCosyra(): void
    {
        $this->runAction('Cosyra remote', LabActions::startCosyra());
    }

    /**
     * Ask before doing something that interrupts work on the host.
     */
    public function confirm(string $what): void
    {
        $this->powerError = null;
        $this->confirming = $what;
    }

    public function cancelConfirm(): void
    {
        $this->confirming = '';
    }

    public function confirmed(): void
    {
        $what = $this->confirming;
        $this->confirming = '';

        match ($what) {
            'launch' => $this->startStrata(replace: true),
            'stop' => $this->runAction('Stop Strata', LabActions::stopStrata()),
            'poweroff' => $this->powerOff(),
            'forget' => $this->forgetHost(),
            default => null,
        };
    }

    private function powerOff(): void
    {
        $host = $this->host();

        if ($host === null) {
            return;
        }

        $this->powerState = 'requested';
        $this->powerError = null;

        $client = SshClient::forHost($host);

        $this->async(static function () use ($client): array {
            $result = (new PowerOffCommand)->execute($client);

            return [
                'accepted' => PowerOffCommand::accepted($result),
                'error' => $result->error ?? $result->trimmedOutput(),
            ];
        })
            ->timeout(40)
            ->finished(function (array $payload): void {
                $this->powerState = $payload['accepted'] ? 'accepted' : '';
                $this->powerError = $payload['accepted'] ? null : 'Could not power off: '.$payload['error'];
            })
            ->failed(function (\Throwable $e): void {
                $this->powerState = '';
                $this->powerError = 'Could not power off: '.$e->getMessage();
            });
    }

    /**
     * Switch the permanent GPU notification on or off.
     */
    public function toggleNotification(bool $enabled): void
    {
        $notification = app(GpuStatusNotification::class);
        $host = $this->host();

        if ($enabled && $host !== null) {
            $notification->enable($host);
        } else {
            $notification->disable();
        }

        $this->notificationEnabled = $enabled && $host !== null;
    }

    private function syncNotificationState(): void
    {
        $notification = app(GpuStatusNotification::class);

        $this->notificationAvailable = $notification->isAvailable();
        $this->notificationEnabled = $notification->isEnabled();
    }

    /**
     * Open the terminal modal for a catalog command and run it detached.
     */
    private function runAction(string $label, string $command): void
    {
        $this->runInTerminal(
            $label,
            static fn (string $logPath): RunActionCommand => new RunActionCommand($command, $logPath),
        );
    }

    /**
     * Open the terminal modal for a user-defined custom command and run
     * it on the host inside a detached tmux session.
     */
    public function openCustomCommand(int $id): void
    {
        $command = CustomCommand::find($id);

        if ($command === null) {
            return;
        }

        $this->runInTerminal(
            $command->name,
            static fn (string $logPath): RunTmuxCommand => new RunTmuxCommand(
                $command->command,
                $logPath,
                'hlc-'.Str::lower(Str::random(12)),
            ),
        );
    }

    /**
     * Open the add-custom-command modal with a fresh form.
     */
    public function startAddCommand(): void
    {
        $this->commandName = '';
        $this->commandText = '';
        $this->commandError = null;
        $this->addingCommand = true;
    }

    public function cancelAddCommand(): void
    {
        $this->addingCommand = false;
    }

    /**
     * Validate and store the filled-in custom command, then close the
     * modal so the Actions tab lists it.
     */
    public function saveCustomCommand(): void
    {
        $name = trim($this->commandName);
        $command = trim($this->commandText);

        if ($name === '' || $command === '') {
            $this->commandError = 'Both a name and a command are required.';

            return;
        }

        CustomCommand::create([
            'name' => $name,
            'command' => $command,
        ]);

        $this->syncCustomCommands();
        $this->addingCommand = false;
    }

    public function deleteCustomCommand(int $id): void
    {
        CustomCommand::whereKey($id)->delete();

        $this->syncCustomCommands();
    }

    private function syncCustomCommands(): void
    {
        $this->customCommands = CustomCommand::orderBy('id')->get()->all();
    }

    /**
     * Reset the terminal modal state for a new run and start $makeStart
     * on the host. The callable receives the freshly generated log path
     * so each start command wraps the same command string it was given.
     *
     * @param  callable(string): RemoteCommand  $makeStart
     */
    private function runInTerminal(string $label, callable $makeStart): void
    {
        $host = $this->host();

        if ($host === null) {
            return;
        }

        $this->action = ['label' => $label];
        $this->actionStatus = 'running';
        $this->actionExitCode = 0;
        $this->actionOutput = '';
        $this->actionOffset = 0;
        $this->actionUpdate = 0;
        $this->actionError = null;
        $this->actionPollStartedAt = 0;
        $this->actionFailures = 0;
        $this->actionLogPath = '/tmp/hlc-action-'.Str::lower(Str::random(12)).'.log';

        $client = SshClient::forHost($host);
        $start = $makeStart($this->actionLogPath);

        $this->async(static function () use ($client, $start): array {
            $result = $start->execute($client);

            return [
                'ok' => $result->successful(),
                'error' => $result->error,
            ];
        })
            ->timeout(30)
            ->finished(function (array $payload): void {
                if ($payload['ok'] !== true) {
                    $this->actionStatus = 'failed';
                    $this->actionError = $payload['error'] ?? 'Could not start the action.';
                }
            })
            ->failed(function (\Throwable $e): void {
                $this->actionStatus = 'failed';
                $this->actionError = $e->getMessage();
            });
    }

    /**
     * Stream the next chunk of the running action's log into the modal.
     * Cheap no-op while no action is running.
     */
    #[Poll(1000)]
    public function pollAction(): void
    {
        if ($this->action === null || $this->actionStatus !== 'running' || time() - $this->actionPollStartedAt < 12) {
            return;
        }

        $host = $this->host();

        if ($host === null) {
            $this->actionStatus = 'failed';
            $this->actionError = 'Host not found.';

            return;
        }

        $this->actionPollStartedAt = time();

        $client = SshClient::forHost($host);
        $logPath = $this->actionLogPath;
        $offset = $this->actionOffset;

        $this->async(static function () use ($client, $logPath, $offset): array {
            $result = (new TailActionLogCommand($logPath, $offset))->execute($client);

            return [
                'logPath' => $logPath,
                'offset' => $offset,
                'error' => $result->error,
                'output' => $result->output,
            ];
        })
            ->timeout(30)
            ->finished(function (array $payload): void {
                // A late answer to a poll that was given up on, or to a
                // previous run: its bytes are already shown, or not wanted.
                if ($payload['logPath'] !== $this->actionLogPath || $payload['offset'] !== $this->actionOffset) {
                    return;
                }

                $this->actionPollStartedAt = 0;

                if ($payload['error'] !== null) {
                    $this->tailFailed();

                    return;
                }

                $this->actionFailures = 0;
                $this->appendOutput($payload['output']);
            })
            ->failed(function (\Throwable $e): void {
                $this->actionPollStartedAt = 0;
                $this->tailFailed();
            });
    }

    /**
     * A single failed poll is normal on a phone; several in a row are not.
     */
    private function tailFailed(): void
    {
        if (++$this->actionFailures >= self::TAIL_FAILURE_LIMIT) {
            $this->actionStatus = 'lost';
        }
    }

    /**
     * Pick a lost stream up again where it stopped.
     */
    public function reconnectAction(): void
    {
        $this->actionFailures = 0;
        $this->actionPollStartedAt = 0;
        $this->actionStatus = 'running';
    }

    private function appendOutput(string $output): void
    {
        $consumed = ActionLogParser::consume($output);

        if ($consumed['content'] !== '') {
            $this->actionOutput .= $consumed['content'];

            if (strlen($this->actionOutput) > self::OUTPUT_LIMIT) {
                $this->actionOutput = "…(earlier output truncated)…\n"
                    .substr($this->actionOutput, -intdiv(self::OUTPUT_LIMIT, 2));
            }
        }

        $this->actionOffset += strlen($consumed['content']);

        if ($consumed['exitCode'] !== null) {
            $this->actionStatus = 'finished';
            $this->actionExitCode = $consumed['exitCode'];
        }

        $this->actionUpdate++;
    }

    public function closeAction(): void
    {
        $this->action = null;
        $this->actionStatus = '';
        $this->actionOutput = '';
        $this->actionOffset = 0;
        $this->actionError = null;
        $this->actionLogPath = '';
    }

    private function forgetHost(): void
    {
        app(GpuStatusNotification::class)->disable();
        Host::whereKey($this->hostId)->delete();

        $this->snapshot = null;
        $this->fetchError = null;
        $this->lastUpdated = null;
        $this->fetchStartedAt = 0;
        $this->gpuTempHistory = [];
        $this->speedHistory = [];
        $this->selectedPreset = '';
        $this->powerState = '';
        $this->tab = self::TAB_MONITOR;
        $this->notificationEnabled = false;
        $this->closeAction();
        $this->host();
    }

    public function render(): View
    {
        return view('native.dashboard');
    }
}
