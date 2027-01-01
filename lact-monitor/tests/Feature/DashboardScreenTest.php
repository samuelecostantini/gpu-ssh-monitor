<?php

namespace Tests\Feature;

use App\Data\Gpu;
use App\Data\GpuStats;
use App\Data\LabSnapshot;
use App\Data\StrataPreset;
use App\Data\StrataStatus;
use App\Data\SystemStats;
use App\Models\Host;
use App\NativeComponents\Dashboard;
use App\NativeComponents\StrataMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Native\Mobile\AsyncTask;
use Native\Mobile\Testing\Native;
use Native\Mobile\Testing\TestableComponent;
use Tests\TestCase;

class DashboardScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        AsyncTask::clearFake();

        parent::tearDown();
    }

    /**
     * The dashboard for a host nothing listens on, showing $snapshot.
     */
    private function dashboard(?LabSnapshot $snapshot = null): TestableComponent
    {
        Host::factory()->create([
            'name' => 'Lab Machine',
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        return Native::test(Dashboard::class)
            ->set('snapshot', $snapshot)
            ->set('fetchError', null);
    }

    private function snapshot(string $strataState = StrataStatus::IDLE, string $launch = 'fast-model', ?string $openCodeUrl = null): LabSnapshot
    {
        return new LabSnapshot(
            system: new SystemStats(
                cpuUsagePercent: 42.0,
                perCoreUsage: [0 => 50.0, 1 => 33.3],
                loadAvg: [1.5, 1.25, 0.75],
                memTotalBytes: 107374182400,
                memUsedBytes: 53687091200,
                temps: ['CPU Tctl' => 55.5],
            ),
            gpus: [
                new Gpu(index: 0, pciId: '0000:13:00.0', name: 'Raphael', gpuType: 'Integrated'),
                new Gpu(index: 1, pciId: '0000:03:00.0', name: 'RX 7900 XTX', gpuType: 'Dedicated'),
            ],
            gpuStats: [1 => new GpuStats(
                powerUsageW: 240.0,
                powerCapW: 402.0,
                temperatures: ['edge' => 61, 'junction' => 78, 'mem' => 84],
                vramUsedMiB: 13980,
                vramTotalMiB: 24560,
                busyPercent: 97,
            )],
            strata: new StrataStatus(
                state: $strataState,
                launch: $launch,
                model: 'fast-model-q4',
                context: 131072,
                lastTokensPerSecond: 77.0,
                slots: [['state' => 'idle', 'heldTokens' => 26915, 'generated' => null, 'tokensPerSecond' => null]],
                uptimeSeconds: 3900,
                totalOutputTokens: 3226,
            ),
            presets: [
                new StrataPreset('Fast Model', 'Q4', 'qwen', 131072),
                new StrataPreset("It's big", 'Q8', 'qwen', 262144),
            ],
            openCodeInstalled: true,
            openCodeUrl: $openCodeUrl,
            uptimeSeconds: 7200,
        );
    }

    public function test_it_shows_an_empty_state_when_there_are_no_hosts(): void
    {
        Native::test(Dashboard::class)
            ->assertSee('Home Lab Companion')
            ->assertSee('No lab host yet')
            ->assertSee('Add host');
    }

    public function test_it_monitors_the_earliest_saved_host(): void
    {
        Host::factory()->create([
            'id' => 1,
            'name' => 'Lab Machine',
            'host' => '127.0.0.1',
            'port' => 1, // nothing listens: connection is refused immediately
            'user' => 'test',
            'password' => 'test',
        ]);
        Host::factory()->create([
            'id' => 2,
            'name' => 'Backup Box',
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        Native::test(Dashboard::class)
            ->assertSee('Lab Machine')
            ->assertDontSee('Backup Box');
    }

    public function test_it_shows_an_error_when_the_host_is_unreachable(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1, // nothing listens: connection is refused immediately
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        Native::test(Dashboard::class)
            ->assertSee('test@127.0.0.1:1')
            ->assertSee('Not connected')
            ->assertSee('Cannot reach');
    }

    public function test_it_shows_strata_the_working_gpu_and_the_system(): void
    {
        $this->dashboard($this->snapshot())
            ->assertSee('Live · up 2h 0m')
            ->assertSee('Fast Model')
            ->assertSee('Ready')
            ->assertSee('tok/s last')
            ->assertSee('26.9K / 131.1K')
            ->assertSee('1h 5m')
            ->assertSee('RX 7900 XTX')
            ->assertSee('84°')
            ->assertSee('13.7 / 24 GiB')
            ->assertSee('240 / 402 W')
            ->assertSee('97%')
            ->assertSee('42% · load 1.50')
            ->assertSee('50 GiB / 100 GiB')
            ->assertSee('CPU Tctl')
            ->assertDontSee('Throttled');
    }

    public function test_it_offers_to_launch_a_model_when_strata_is_stopped(): void
    {
        $this->dashboard($this->snapshot(StrataStatus::OFFLINE, launch: ''))
            ->assertSee('Stopped')
            ->assertSee('Launch a model')
            ->assertDontSee('tok/s last');
    }

    public function test_it_launches_the_picked_preset_directly_when_nothing_runs(): void
    {
        $test = $this->dashboard($this->snapshot(StrataStatus::OFFLINE, launch: ''))
            ->call('selectPreset', 1)
            ->call('launchStrata')
            ->assertSee("Strata · It's big")
            ->assertSee('Could not start'); // no SSH server in tests

        $this->assertSame('', $test->get('confirming'));
    }

    public function test_it_asks_before_replacing_a_running_model(): void
    {
        $test = $this->dashboard($this->snapshot())
            ->call('selectPreset', 1)
            ->call('launchStrata')
            ->assertSee("Switch to It's big?");

        $this->assertNull($test->get('action'));

        $test->call('confirmed')->assertSee("Strata · It's big");
        $this->assertSame('', $test->get('confirming'));
    }

    public function test_it_does_nothing_when_a_confirmation_is_cancelled(): void
    {
        $test = $this->dashboard($this->snapshot())
            ->call('confirm', 'stop')
            ->assertSee('Stop Strata?')
            ->call('cancelConfirm');

        $this->assertNull($test->get('action'));
        $this->assertSame('', $test->get('confirming'));
    }

    public function test_it_offers_to_start_opencode_only_while_it_is_stopped(): void
    {
        $this->dashboard($this->snapshot(openCodeUrl: 'http://127.0.0.1:4096'))
            ->assertSee('Running at http://127.0.0.1:4096');
    }

    public function test_it_opens_a_terminal_for_opencode(): void
    {
        $this->dashboard($this->snapshot())
            ->call('startOpenCode')
            ->assertSee('OpenCode service')
            ->assertSee('Could not start');
    }

    public function test_it_powers_off_only_after_confirmation_and_reports_a_failure(): void
    {
        $test = $this->dashboard($this->snapshot())
            ->call('confirm', 'poweroff')
            ->assertSee('Power off Lab Machine?');

        $this->assertSame('', $test->get('powerState'));

        $test->call('confirmed')->assertSee('Could not power off');
        $this->assertSame('', $test->get('powerState'));
    }

    public function test_it_reports_the_machine_as_off_once_it_stops_answering(): void
    {
        $test = $this->dashboard($this->snapshot())->set('powerState', 'accepted');
        $test->assertSee('Lab Machine is shutting down…');

        $test->set('fetchStartedAt', 0)->call('refresh')->assertSee('Lab Machine is powered off.');
    }

    public function test_it_polls_again_after_a_dropped_result(): void
    {
        $test = $this->dashboard($this->snapshot())->set('fetchStartedAt', time())->call('refresh');
        $this->assertNull($test->get('fetchError'));

        $test->set('fetchStartedAt', time() - 60)->call('refresh');
        $this->assertNotNull($test->get('fetchError'));
    }

    public function test_it_gives_up_on_a_terminal_only_after_repeated_failures(): void
    {
        $test = $this->dashboard()
            ->set('action', ['label' => 'Some command'])
            ->set('actionStatus', 'running')
            ->call('pollAction')
            ->assertSee('Running…');

        for ($i = 1; $i < Dashboard::TAIL_FAILURE_LIMIT; $i++) {
            $test->call('pollAction');
        }

        $test->assertSee('Connection lost')->assertSee('Reconnect');
    }

    public function test_it_closes_the_terminal_modal(): void
    {
        $test = $this->dashboard()
            ->set('action', ['label' => 'Some command'])
            ->set('actionStatus', 'finished')
            ->set('actionOutput', "some output\n")
            ->call('closeAction');

        $this->assertNull($test->get('action'));
        $this->assertSame('', $test->get('actionStatus'));
        $this->assertSame('', $test->get('actionOutput'));
    }

    public function test_it_asks_for_the_password_again_when_it_cannot_be_decrypted(): void
    {
        $host = Host::factory()->create();
        DB::table('hosts')->update(['password' => 'encrypted with a lost key']);
        AsyncTask::fake();

        Native::test(Dashboard::class)->assertSee('No usable password is saved');

        $host->refresh()->update(['password' => 'new']);
        $this->assertSame('new', $host->fresh()->password);
    }

    public function test_it_forgets_the_host(): void
    {
        $this->dashboard()
            ->call('confirm', 'forget')
            ->call('confirmed')
            ->assertSee('No lab host yet');

        $this->assertDatabaseCount('hosts', 0);
    }

    public function test_the_strata_screen_lists_slots_and_recent_requests(): void
    {
        $this->dashboard();

        Native::test(StrataMonitor::class, ['id' => (string) Host::first()->id])
            ->set('fetchError', null)
            ->set('snapshot', new LabSnapshot(strata: new StrataStatus(
                state: StrataStatus::GENERATING,
                model: 'fast-model-q4',
                context: 131072,
                tokensPerSecond: 63.4,
                slots: [['state' => 'generating', 'heldTokens' => 2000, 'generated' => 40, 'tokensPerSecond' => 63.4]],
                recent: [['time' => time() - 120, 'promptTokens' => 26608, 'outputTokens' => 308, 'duration' => 4.4, 'tokensPerSecond' => 77.0, 'finish' => 'stop']],
            )))
            ->assertSee('Generating')
            ->assertSee('tokens per second')
            ->assertSee('Slot 1 · generating at 63 tok/s')
            ->assertSee('26.6K in, 308 out')
            ->assertSee('77 tok/s');
    }
}
