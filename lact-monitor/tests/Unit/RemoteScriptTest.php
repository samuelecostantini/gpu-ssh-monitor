<?php

namespace Tests\Unit;

use App\Parsers\ActionLogParser;
use App\Ssh\RemoteScript;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class RemoteScriptTest extends TestCase
{
    #[TestWith(['echo hi', 0])]
    #[TestWith(['echo hi; exit 3', 3])]
    #[TestWith(['echo hi; false # comment', 1])]
    #[TestWith(['printf hi', 0])]
    public function test_it_always_reports_the_exit_code(string $script, int $expected): void
    {
        exec('sh -c '.escapeshellarg(RemoteScript::reportingExitCode($script)), $lines);

        $chunk = ActionLogParser::consume(implode("\n", $lines)."\n");

        $this->assertSame($expected, $chunk['exitCode']);
        $this->assertStringContainsString('hi', $chunk['content']);
    }
}
