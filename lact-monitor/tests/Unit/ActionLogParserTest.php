<?php

namespace Tests\Unit;

use App\Parsers\ActionLogParser;
use PHPUnit\Framework\TestCase;

class ActionLogParserTest extends TestCase
{
    public function test_it_returns_complete_lines_and_holds_back_the_partial_tail(): void
    {
        $result = ActionLogParser::consume("first\nsecond\npar");

        $this->assertSame("first\nsecond\n", $result['content']);
        $this->assertSame('par', $result['partial']);
        $this->assertNull($result['exitCode']);
    }

    public function test_it_holds_everything_when_no_line_is_complete_yet(): void
    {
        $result = ActionLogParser::consume('still typing');

        $this->assertSame('', $result['content']);
        $this->assertSame('still typing', $result['partial']);
        $this->assertNull($result['exitCode']);
    }

    public function test_it_cuts_the_stream_at_the_exit_sentinel(): void
    {
        $result = ActionLogParser::consume("done\n".ActionLogParser::SENTINEL.'0');

        $this->assertSame("done\n", $result['content']);
        $this->assertSame('', $result['partial']);
        $this->assertSame(0, $result['exitCode']);
    }

    public function test_it_reports_a_nonzero_exit_code_from_the_sentinel(): void
    {
        $result = ActionLogParser::consume("boom\n".ActionLogParser::SENTINEL.'7\n');

        $this->assertSame("boom\n", $result['content']);
        $this->assertSame(7, $result['exitCode']);
    }

    public function test_it_keeps_the_sentinel_as_plain_output_when_it_is_not_line_anchored(): void
    {
        // A chunk that merely mentions the sentinel mid-line must not end
        // the stream — only a newline-anchored sentinel counts.
        $result = ActionLogParser::consume('see '.ActionLogParser::SENTINEL."9 inside text\n");

        $this->assertNull($result['exitCode']);
        $this->assertSame('see '.ActionLogParser::SENTINEL."9 inside text\n", $result['content']);
    }

    public function test_it_normalizes_crlf_line_endings(): void
    {
        $result = ActionLogParser::consume("a\r\nb\r\n");

        $this->assertSame("a\nb\n", $result['content']);
        $this->assertSame('', $result['partial']);
        $this->assertNull($result['exitCode']);
    }
}
