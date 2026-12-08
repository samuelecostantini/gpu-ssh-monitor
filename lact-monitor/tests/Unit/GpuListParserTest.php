<?php

namespace Tests\Unit;

use App\Parsers\GpuListParser;
use PHPUnit\Framework\TestCase;

class GpuListParserTest extends TestCase
{
    private const SAMPLE_OUTPUT = <<<'OUTPUT'
        0: 10DE:2704-1462:5110-0000:09:00.0 (GeForce RTX 4080) [Dedicated]
        OUTPUT;

    private const DUAL_GPU_OUTPUT = <<<'OUTPUT'
        0: 10DE:2704-1462:5110-0000:09:00.0 (GeForce RTX 4080) [Dedicated]
        1: 1002:1636-1DA2:E361-0000:0a:00.0 (AMD Radeon RX 6700 XT) [Dedicated]
        OUTPUT;

    public function test_it_parses_a_single_gpu_line(): void
    {
        $gpus = (new GpuListParser)->parse(self::SAMPLE_OUTPUT);

        $this->assertCount(1, $gpus);
        $this->assertSame(0, $gpus[0]->index);
        $this->assertSame('10DE:2704-1462:5110-0000:09:00.0', $gpus[0]->pciId);
        $this->assertSame('GeForce RTX 4080', $gpus[0]->name);
        $this->assertSame('Dedicated', $gpus[0]->gpuType);
    }

    public function test_it_parses_multiple_gpus(): void
    {
        $gpus = (new GpuListParser)->parse(self::DUAL_GPU_OUTPUT);

        $this->assertCount(2, $gpus);
        $this->assertSame(1, $gpus[1]->index);
        $this->assertSame('1002:1636-1DA2:E361-0000:0a:00.0', $gpus[1]->pciId);
        $this->assertSame('AMD Radeon RX 6700 XT', $gpus[1]->name);
    }

    public function test_it_parses_a_line_without_the_type_bracket(): void
    {
        $gpus = (new GpuListParser)->parse('0: 10DE:2704-1462:5110-0000:09:00.0 (GeForce RTX 4080)');

        $this->assertCount(1, $gpus);
        $this->assertNull($gpus[0]->gpuType);
    }

    public function test_it_ignores_unparsable_lines(): void
    {
        $gpus = (new GpuListParser)->parse(<<<'OUTPUT'
            some warning from the daemon
            0: 10DE:2704-1462:5110-0000:09:00.0 (GeForce RTX 4080) [Dedicated]

            OUTPUT);

        $this->assertCount(1, $gpus);
    }

    public function test_it_returns_an_empty_list_for_empty_output(): void
    {
        $this->assertSame([], (new GpuListParser)->parse(''));
    }
}
