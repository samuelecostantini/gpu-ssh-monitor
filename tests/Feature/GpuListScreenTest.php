<?php

namespace Tests\Feature;

use App\Models\Host;
use App\NativeComponents\GpuList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Native\Mobile\AsyncTask;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class GpuListScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        AsyncTask::clearFake();

        parent::tearDown();
    }

    public function test_it_shows_an_error_when_the_host_is_unreachable(): void
    {
        $host = Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1, // nothing listens: connection is refused immediately
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        Native::test(GpuList::class, params: ['id' => (string) $host->id])
            ->assertSee('Cannot reach');
    }

    public function test_it_shows_an_error_for_an_unknown_host(): void
    {
        AsyncTask::fake();

        Native::test(GpuList::class, params: ['id' => '999'])
            ->assertSee('Host not found.');
    }
}
