<?php

namespace Tests\Feature;

use App\Models\Host;
use App\NativeComponents\Hosts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class HostsScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_shows_an_empty_state_when_there_are_no_hosts(): void
    {
        Native::test(Hosts::class)
            ->assertSee('No hosts yet');
    }

    public function test_it_lists_saved_hosts_with_their_endpoint(): void
    {
        Host::factory()->create([
            'name' => 'Gaming PC',
            'host' => '100.101.102.103',
            'user' => 'samuele',
            'port' => 22,
        ]);

        Native::test(Hosts::class)
            ->assertSee('Gaming PC')
            ->assertSee('samuele@100.101.102.103');
    }

    public function test_it_shows_a_custom_port_in_the_endpoint(): void
    {
        Host::factory()->create([
            'name' => 'Server',
            'host' => '100.101.102.103',
            'user' => 'samuele',
            'port' => 2222,
        ]);

        Native::test(Hosts::class)
            ->assertSee('samuele@100.101.102.103:2222');
    }

    public function test_it_deletes_a_host(): void
    {
        $host = Host::factory()->create();

        Native::test(Hosts::class)
            ->press('remove('.$host->id.')');

        $this->assertDatabaseMissing('hosts', ['id' => $host->id]);
    }
}
