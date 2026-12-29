<?php

namespace Tests\Feature;

use App\Models\CustomCommand;
use App\Models\Host;
use App\NativeComponents\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Native\Mobile\AsyncTask;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class CustomCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        AsyncTask::clearFake();

        parent::tearDown();
    }

    public function test_it_lists_saved_custom_commands_on_the_actions_page(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);
        CustomCommand::factory()->create(['name' => 'Backup the config', 'command' => 'tar -czf /tmp/config.tgz /etc']);

        AsyncTask::fake();

        Native::test(Dashboard::class)
            ->set('tab', 1)
            ->assertSee('Custom commands')
            ->assertSee('Backup the config')
            ->assertSee('tar -czf /tmp/config.tgz /etc');
    }

    public function test_it_shows_an_empty_state_when_there_are_no_custom_commands(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        Native::test(Dashboard::class)
            ->set('tab', 1)
            ->assertSee('No custom commands yet');
    }

    public function test_it_opens_the_add_command_modal_with_a_fresh_form(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        $test = Native::test(Dashboard::class)
            ->set('commandName', 'leftover')
            ->call('startAddCommand')
            ->assertSee('New custom command');

        $this->assertTrue($test->get('addingCommand'));
        $this->assertSame('', $test->get('commandName'));
        $this->assertSame('', $test->get('commandText'));
    }

    public function test_it_rejects_a_custom_command_without_a_name_or_command(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        $test = Native::test(Dashboard::class)
            ->set('addingCommand', true)
            ->set('commandName', '  ')
            ->set('commandText', 'echo hi')
            ->call('saveCustomCommand')
            ->assertSee('Both a name and a command are required.');

        // The modal stays open so the user can fix the form.
        $this->assertTrue($test->get('addingCommand'));
        $this->assertDatabaseCount('custom_commands', 0);
    }

    public function test_it_saves_a_custom_command_and_closes_the_modal(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        $test = Native::test(Dashboard::class)
            ->set('addingCommand', true)
            ->set('commandName', '  Restart the service  ')
            ->set('commandText', '  systemctl --user restart opencode  ')
            ->call('saveCustomCommand');

        $this->assertFalse($test->get('addingCommand'));
        $this->assertDatabaseHas('custom_commands', [
            'name' => 'Restart the service',
            'command' => 'systemctl --user restart opencode',
        ]);
        $test->assertSee('Restart the service');
    }

    public function test_it_runs_a_custom_command_in_the_terminal_modal(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);
        $command = CustomCommand::factory()->create(['name' => 'Tail the log', 'command' => 'tail -f /var/log/syslog']);

        AsyncTask::fake();

        // The fake runs the start command inline, so with no SSH server
        // listening the tmux start comes back failed and the modal shows it.
        Native::test(Dashboard::class)
            ->call('openCustomCommand', $command->id)
            ->assertSee('Tail the log')
            ->assertSee('Could not start');
    }

    public function test_it_ignores_an_unknown_custom_command_id(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        AsyncTask::fake();

        $test = Native::test(Dashboard::class)
            ->call('openCustomCommand', 999);

        $this->assertNull($test->get('action'));
    }

    public function test_it_deletes_a_custom_command(): void
    {
        Host::factory()->create([
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);
        $command = CustomCommand::factory()->create(['name' => 'Doomed command']);

        AsyncTask::fake();

        $test = Native::test(Dashboard::class)
            ->call('deleteCustomCommand', $command->id);

        $this->assertDatabaseMissing('custom_commands', ['id' => $command->id]);
        $test->assertDontSee('Doomed command');
    }
}
