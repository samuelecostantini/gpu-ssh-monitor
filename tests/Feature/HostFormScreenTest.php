<?php

namespace Tests\Feature;

use App\Models\Host;
use App\NativeComponents\HostForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class HostFormScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_host_with_an_encrypted_password(): void
    {
        Native::test(HostForm::class)
            ->input('name', 'Gaming PC')
            ->input('host', 'gaming-pc.tailnet.ts.net')
            ->input('user', 'samuele')
            ->input('password', 's3cret')
            ->tap('Add host');

        $this->assertDatabaseHas('hosts', [
            'name' => 'Gaming PC',
            'host' => 'gaming-pc.tailnet.ts.net',
            'user' => 'samuele',
            'port' => 22,
        ]);

        $host = Host::firstOrFail();

        $this->assertNotSame('s3cret', $host->getRawOriginal('password'));
        $this->assertSame('s3cret', $host->password);
    }

    public function test_it_requires_a_name(): void
    {
        Native::test(HostForm::class)
            ->input('host', '100.101.102.103')
            ->input('user', 'samuele')
            ->input('password', 's3cret')
            ->tap('Add host')
            ->assertSee('Name is required.');

        $this->assertDatabaseCount('hosts', 0);
    }

    public function test_it_requires_a_password_for_new_hosts(): void
    {
        Native::test(HostForm::class)
            ->input('name', 'Gaming PC')
            ->input('host', '100.101.102.103')
            ->input('user', 'samuele')
            ->tap('Add host')
            ->assertSee('Password is required.');

        $this->assertDatabaseCount('hosts', 0);
    }

    public function test_it_rejects_an_invalid_host(): void
    {
        Native::test(HostForm::class)
            ->input('name', 'Gaming PC')
            ->input('host', 'not a host!')
            ->input('user', 'samuele')
            ->input('password', 's3cret')
            ->tap('Add host')
            ->assertSee('Enter a valid IP address or hostname');

        $this->assertDatabaseCount('hosts', 0);
    }

    public function test_it_updates_an_existing_host_and_keeps_the_password_when_left_blank(): void
    {
        $host = Host::factory()->create([
            'name' => 'Old name',
            'host' => '100.101.102.103',
            'user' => 'samuele',
            'password' => 'original',
        ]);

        Native::test(HostForm::class, params: ['id' => (string) $host->id])
            ->assertSee('Old name')
            ->input('name', 'New name')
            ->tap('Save changes');

        $host->refresh();

        $this->assertSame('New name', $host->name);
        $this->assertSame('original', $host->password);
    }

    public function test_it_toggles_use_sudo(): void
    {
        $host = Host::factory()->create();

        Native::test(HostForm::class, params: ['id' => (string) $host->id])
            ->toggle('useSudo', true)
            ->tap('Save changes');

        $this->assertTrue($host->fresh()->use_sudo);
    }
}
