<?php

namespace Tests\Feature;

use App\Data\GpuStats;
use App\Models\Host;
use App\NativeComponents\GpuDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Native\Mobile\AsyncTask;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class GpuDetailScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        AsyncTask::clearFake();

        parent::tearDown();
    }

    public function test_it_shows_an_error_for_an_unknown_host(): void
    {
        AsyncTask::fake();

        Native::test(GpuDetail::class, params: ['id' => '999', 'gpuId' => '0'])
            ->assertSee('Host not found.');
    }

    public function test_it_shows_a_healthy_status_without_a_temperatures_row(): void
    {
        $host = Host::factory()->create(['host' => '127.0.0.1', 'port' => 1]);

        AsyncTask::fake();

        Native::test(GpuDetail::class, params: ['id' => (string) $host->id, 'gpuId' => '0'])
            ->set('stats', new GpuStats(
                gpuClockMhz: 2520,
                temperatures: ['edge' => 55, 'junction' => 65],
                powerUsageW: 85.3,
                powerCapW: 320.0,
            ))
            ->assertSee('Healthy')
            ->assertSee('65°')
            ->assertSee('85.3W')
            ->assertDontSee('55 °C')
            ->assertDontSee('JUNCTION');
    }

    public function test_it_flags_throttled_status(): void
    {
        $host = Host::factory()->create(['host' => '127.0.0.1', 'port' => 1]);

        AsyncTask::fake();

        Native::test(GpuDetail::class, params: ['id' => (string) $host->id, 'gpuId' => '0'])
            ->set('stats', new GpuStats(throttling: 'Power limit'))
            ->assertSee('Throttled: Power limit');
    }

    public function test_it_records_timestamped_samples_for_the_charts(): void
    {
        $host = Host::factory()->create(['host' => '127.0.0.1', 'port' => 1]);

        AsyncTask::fake();

        $test = Native::test(GpuDetail::class, params: ['id' => (string) $host->id, 'gpuId' => '0'])
            ->set('stats', new GpuStats(
                temperatures: ['edge' => 55, 'junction' => 65],
                powerUsageW: 80.0,
            ))
            ->call('recordSample');

        $tempHistory = $test->get('tempHistory');
        $powerHistory = $test->get('powerHistory');

        $this->assertCount(2, $tempHistory);
        $this->assertSame(55.0, $tempHistory['edge'][0]['v']);
        $this->assertSame(65.0, $tempHistory['junction'][0]['v']);
        $this->assertArrayHasKey('t', $tempHistory['edge'][0]);
        $this->assertSame(80.0, $powerHistory[0]['v']);
        $this->assertArrayHasKey('t', $powerHistory[0]);

        $test->assertSee('Trend')
            ->assertSee('Temperature');
    }

    public function test_chart_history_is_capped_at_the_limit(): void
    {
        $host = Host::factory()->create(['host' => '127.0.0.1', 'port' => 1]);

        AsyncTask::fake();

        $test = Native::test(GpuDetail::class, params: ['id' => (string) $host->id, 'gpuId' => '0'])
            ->set('stats', new GpuStats(temperatures: ['edge' => 50]));

        for ($i = 0; $i < GpuDetail::HISTORY_LIMIT + 6; $i++) {
            $test->call('recordSample');
        }

        $history = $test->get('tempHistory');

        $this->assertCount(GpuDetail::HISTORY_LIMIT, $history['edge']);
        $this->assertSame(50.0, $history['edge'][0]['v']);
    }
}
