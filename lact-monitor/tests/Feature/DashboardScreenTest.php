<?php

namespace Tests\Feature;

use App\Data\Gpu;
use App\Data\GpuStats;
use App\Data\LabActions;
use App\Data\SystemStats;
use App\Models\Host;
use App\NativeComponents\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Native\Mobile\AsyncTask;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class DashboardScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        AsyncTask::clearFake();

        parent::tearDown();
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
            ->assertSee('Cannot reach')
            ->assertSee('GPU list unavailable.');
    }

    public function test_it_renders_the_monitor_tab_after_a_successful_poll(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        Native::test(Dashboard::class)
            ->set('system', new SystemStats(
                cpuUsagePercent: 42.0,
                perCoreUsage: [0 => 50.0, 1 => 33.3],
                loadAvg: [1.5, 1.25, 0.75],
                memTotalBytes: 107374182400,      // 100 GiB
                memUsedBytes: 53687091200,        // 50 GiB
                memAvailableBytes: 42949672960,   // 40 GiB
                swapTotalBytes: 8589934592,       // 8 GiB
                swapUsedBytes: 0,
                temps: ['Tctl' => 55.5, 'Tdie' => 48.2],
            ))
            ->set('gpus', [new Gpu(index: 0, pciId: '0000:01:00.0', name: 'AMD Radeon RX 7900 XTX')])
            ->set('gpuStats', [
                0 => new GpuStats(
                    temperatures: ['edge' => 61],
                    powerUsageW: 120.0,
                    vramUsedMiB: 4096,
                    vramTotalMiB: 24576,
                ),
            ])
            ->set('lastUpdated', '12:34:56')
            ->set('systemError', null)
            ->assertSee('Live')
            ->assertSee('12:34:56')
            ->assertSee('42%')
            ->assertSee('Core 0')
            ->assertSee('50%')
            ->assertSee('33%')
            ->assertSee('Load 1.50 · 1.25 · 0.75')
            ->assertSee('100 GiB total')
            ->assertSee('50 GiB / 100 GiB (40 GiB free)')
            ->assertSee('0 B / 8 GiB')
            ->assertSee('Tctl')
            ->assertSee('55.5°C')
            ->assertSee('Tdie')
            ->assertSee('48.2°C')
            ->assertSee('AMD Radeon RX 7900 XTX')
            ->assertSee('4096 / 24576 MiB')
            ->assertSee('61°C · 120W')
            ->assertSee('0000:01:00.0')
            ->assertDontSee('Throttled');
    }

    public function test_it_opens_a_terminal_modal_for_an_action(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        // The fake runs the start command inline, so with no SSH server
        // listening the action comes back failed and the modal shows it.
        Native::test(Dashboard::class)
            ->call('openAction', 'strata')
            ->assertSee('Launch Strata')
            ->assertSee('Could not start');
    }

    public function test_it_ignores_an_unknown_action_key(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        $test = Native::test(Dashboard::class)
            ->call('openAction', 'not-an-action');

        $this->assertNull($test->get('action'));
    }

    public function test_it_marks_a_running_action_lost_when_the_link_drops(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        Native::test(Dashboard::class)
            ->set('action', LabActions::find('strata'))
            ->set('actionStatus', 'running')
            ->call('pollAction')
            ->assertSee('Connection lost');
    }

    public function test_it_closes_the_terminal_modal(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        $test = Native::test(Dashboard::class)
            ->set('action', LabActions::find('strata'))
            ->set('actionStatus', 'finished')
            ->set('actionOutput', "some output\n")
            ->call('closeAction');

        $this->assertNull($test->get('action'));
        $this->assertSame('', $test->get('actionStatus'));
        $this->assertSame('', $test->get('actionOutput'));
    }

    public function test_it_switches_to_the_actions_page(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        $test = Native::test(Dashboard::class)
            ->call('setTab', 1)
            ->assertSee('Remote actions')
            ->assertSee('Powering off needs passwordless sudo');

        $this->assertSame(1, $test->get('tab'));
    }

    public function test_it_forgets_the_host(): void
    {
        $host = Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        Native::test(Dashboard::class)
            ->call('forgetHost')
            ->assertSee('No lab host yet');

        $this->assertDatabaseMissing('hosts', ['id' => $host->id]);
    }
}
