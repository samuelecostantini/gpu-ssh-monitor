<?php

namespace Tests\Unit;

use App\Ssh\CommandResult;
use App\Ssh\Commands\RunTmuxCommand;
use App\Ssh\SshClient;
use Mockery;
use PHPUnit\Framework\TestCase;

class RunTmuxCommandTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_it_launches_the_command_in_a_detached_tmux_session(): void
    {
        $captured = '';

        $ssh = Mockery::mock(SshClient::class);
        $ssh->shouldReceive('run')
            ->once()
            ->withArgs(function (string $command, bool $withSudo) use (&$captured): bool {
                $captured = $command;
                $this->assertFalse($withSudo);

                return true;
            })
            ->andReturn(new CommandResult(0, '__HLC_STARTED'));

        $result = (new RunTmuxCommand('echo hi', '/tmp/hlc-action-abc.log', 'hlc-abc'))->execute($ssh);

        $this->assertTrue($result->successful());
        $this->assertStringStartsWith('tmux new-session -d ', $captured);
        $this->assertStringContainsString('hlc-abc', $captured);
        $this->assertStringContainsString('echo hi', $captured);
        $this->assertStringContainsString('/tmp/hlc-action-abc.log', $captured);
        // The wrapped command must append the exit sentinel the tail poll
        // and the terminal modal rely on to know when the run is over.
        $this->assertStringContainsString('__HLC_EXIT:', $captured);
    }
}
