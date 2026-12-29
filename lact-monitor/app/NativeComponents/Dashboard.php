<?php

namespace App\NativeComponents;

use App\Data\Gpu;
use App\Data\GpuStats;
use App\Data\LabActions;
use App\Data\SystemStats;
use App\Models\CustomCommand;
use App\Models\Host;
use App\Parsers\ActionLogParser;
use App\Parsers\GpuListParser;
use App\Parsers\GpuStatsParser;
use App\Parsers\SystemStatsParser;
use App\Ssh\Commands\GpuStatsCommand;
use App\Ssh\Commands\ListGpusCommand;
use App\Ssh\Commands\RemoteCommand;
use App\Ssh\Commands\RunActionCommand;
use App\Ssh\Commands\RunTmuxCommand;
use App\Ssh\Commands\SystemStatsCommand;
use App\Ssh\Commands\TailActionLogCommand;
use App\Ssh\SshClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Native\Mobile\Attributes\Poll;
use Native\Mobile\Edge\NativeComponent;
use RuntimeException;

/**
 * The home screen: a single lab host behind a Monitor | Actions pager.
 *
 * Monitor polls GPU + system stats every few seconds; Actions starts
 * remote commands detached on the host — catalog actions via nohup,
 * user-defined custom commands inside a detached tmux session — and
 * streams their log file into a full-screen terminal modal (one tail
 * poll per second while it runs).
 */
class Dashboard extends NativeComponent
{
    /** Bytes of action output kept before the buffer is truncated. */
    public const OUTPUT_LIMIT = 131072;

    /** Lines the terminal modal renders (the newest ones). */
    public const LINE_LIMIT = 400;

    public ?int $hostId = null;

    public string $hostName = '';

    public string $hostEndpoint = '';

    public bool $noHost = false;

    /** Pager page: 0 = Monitor, 1 = Actions. */
    public int $tab = 0;

    public ?SystemStats $system = null;

    public ?string $systemError = null;

    public bool $systemInFlight = false;

    public ?string $lastUpdated = null;

    /** @var list<Gpu> */
    public array $gpus = [];

    /** @var array<int, GpuStats> keyed by GPU index */
    public array $gpuStats = [];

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

    public bool $actionInFlight = false;

    public string $actionLogPath = '';

    public function mount(): void
    {
        $host = Host::orderBy('id')->first();

        if ($host === null) {
            $this->noHost = true;

            return;
        }

        $this->hostId = $host->id;
        $this->hostName = $host->name;
        $this->hostEndpoint = $host->endpointLabel();
        $this->customCommands = CustomCommand::orderBy('id')->get()->all();

        $this->fetch();
    }

    public function retry(): void
    {
        $this->fetch();
    }

    public function setTab(int $page): void
    {
        $this->tab = $page;
    }

    /**
     * Re-poll the live stats. Dispatches background work, so the render
     * loop is never blocked by SSH latency.
     */
    #[Poll(3000)]
    public function refresh(): void
    {
        $this->fetch();
    }

    private function fetch(): void
    {
        if ($this->systemInFlight || $this->hostId === null) {
            return;
        }

        $host = Host::find($this->hostId);

        if ($host === null) {
            $this->noHost = true;

            return;
        }

        $this->hostName = $host->name;
        $this->hostEndpoint = $host->endpointLabel();
        $this->systemInFlight = true;
        $this->systemError = null;

        $client = SshClient::forHost($host);

        $this->async(static function () use ($client): array {
            $gpuResult = (new ListGpusCommand)->execute($client);

            if (! $gpuResult->successful()) {
                throw new RuntimeException(
                    $gpuResult->error ?? 'lact cli list-gpus failed (exit '.$gpuResult->exitCode.'): '.$gpuResult->trimmedOutput()
                );
            }

            $gpus = (new GpuListParser)->parse($gpuResult->output);

            $systemResult = (new SystemStatsCommand)->execute($client);
            $system = $systemResult->successful()
                ? (new SystemStatsParser)->parse($systemResult->output)
                : null;

            $gpuStats = [];

            foreach ($gpus as $gpu) {
                $statsResult = (new GpuStatsCommand($gpu->index))->execute($client);

                if ($statsResult->successful()) {
                    $gpuStats[$gpu->index] = (new GpuStatsParser)->parse($statsResult->output)->toArray();
                }
            }

            // Async results survive the trip back as JSON-normalized arrays,
            // so hand back plain data and rebuild the DTOs in finished().
            return [
                'gpus' => array_map(static fn (Gpu $gpu): array => $gpu->toArray(), $gpus),
                'system' => $system?->toArray(),
                'gpuStats' => $gpuStats,
            ];
        })
            ->timeout(30)
            ->finished(function (array $payload): void {
                $this->gpus = array_map(Gpu::fromArray(...), $payload['gpus']);
                $this->system = isset($payload['system']) && is_array($payload['system'])
                    ? SystemStats::fromArray($payload['system'])
                    : null;

                $this->gpuStats = [];

                foreach ($payload['gpuStats'] as $index => $stats) {
                    $this->gpuStats[(int) $index] = GpuStats::fromArray($stats);
                }

                $this->lastUpdated = now()->format('H:i:s');
                $this->systemInFlight = false;
            })
            ->failed(function (\Throwable $e): void {
                // Keep the last good readings on screen; only surface the
                // error once, so a flaky link doesn't flicker the whole view.
                Log::warning('Dashboard fetch failed', ['host' => $this->hostId, 'error' => $e->getMessage()]);
                $this->systemError ??= $e->getMessage();
                $this->systemInFlight = false;
            });
    }

    /**
     * Open the terminal modal for one catalog action and start it on the
     * host, detached: the SSH session returns at once and the modal then
     * polls the action's log file until the exit sentinel shows up.
     */
    public function openAction(string $key): void
    {
        $action = LabActions::find($key);

        if ($action === null) {
            return;
        }

        $this->runInTerminal(
            $action['label'],
            static fn (string $logPath): RunActionCommand => new RunActionCommand($action['command'], $logPath),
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
        if ($this->hostId === null) {
            return;
        }

        $host = Host::find($this->hostId);

        if ($host === null) {
            $this->noHost = true;

            return;
        }

        $this->action = ['label' => $label];
        $this->actionStatus = 'running';
        $this->actionExitCode = 0;
        $this->actionOutput = '';
        $this->actionOffset = 0;
        $this->actionUpdate = 0;
        $this->actionError = null;
        $this->actionInFlight = false;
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
        if ($this->action === null || $this->actionStatus !== 'running' || $this->actionInFlight) {
            return;
        }

        $host = Host::find($this->hostId);

        if ($host === null) {
            $this->actionStatus = 'failed';
            $this->actionError = 'Host not found.';

            return;
        }

        $this->actionInFlight = true;

        $client = SshClient::forHost($host);
        $tail = new TailActionLogCommand($this->actionLogPath, $this->actionOffset);

        $this->async(static function () use ($client, $tail): array {
            $result = $tail->execute($client);

            return [
                'error' => $result->error,
                'output' => $result->output,
            ];
        })
            ->timeout(30)
            ->finished(function (array $payload): void {
                $this->actionInFlight = false;

                if ($payload['error'] !== null) {
                    // The link dropped mid-run — for the poweroff action
                    // that is the expected ending.
                    $this->actionStatus = 'lost';

                    return;
                }

                $consumed = ActionLogParser::consume($payload['output']);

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
            })
            ->failed(function (\Throwable $e): void {
                $this->actionInFlight = false;
            });
    }

    public function closeAction(): void
    {
        $this->action = null;
        $this->actionStatus = '';
        $this->actionOutput = '';
        $this->actionOffset = 0;
        $this->actionError = null;
        $this->actionInFlight = false;
    }

    public function forgetHost(): void
    {
        if ($this->hostId !== null) {
            Host::whereKey($this->hostId)->delete();
        }

        $this->hostId = null;
        $this->hostName = '';
        $this->hostEndpoint = '';
        $this->noHost = true;
        $this->tab = 0;
        $this->system = null;
        $this->systemError = null;
        $this->gpus = [];
        $this->gpuStats = [];
        $this->lastUpdated = null;
        $this->closeAction();
    }

    public function render(): View
    {
        return view('native.dashboard');
    }
}
