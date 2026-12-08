<?php

namespace Tests\Unit;

use App\Parsers\GpuInfoParser;
use PHPUnit\Framework\TestCase;

class GpuInfoParserTest extends TestCase
{
    private const SAMPLE_OUTPUT = <<<'OUTPUT'
        GPU 10DE:2704-1462:5110-0000:09:00.0:
        =====================================
        GPU Model: GeForce RTX 4080 (0x10DE:0x2704)
        Card Manufacturer: Micro-Star International Co., Ltd. [MSI] (0x1462)
        Card Model: Unknown (0x5110)
        Driver Used: nvidia 570.124.04
        VBIOS Version: 95.03.1E.00.60
        VRAM Size: 16376 MiB
        GPU Family: Ada
        Cuda Cores: 9728
        SM Count: 76
        ROP Count: 112 (14 \ 8)
        VRAM Type: GDDR6x
        VRAM Manufacturer: Micron
        L2 Cache: 65536 KiB
        Resizeable bar: Enabled
        CPU Accessible VRAM: Enabled
        OUTPUT;

    public function test_it_extracts_the_gpu_id_from_the_header(): void
    {
        $info = (new GpuInfoParser)->parse(self::SAMPLE_OUTPUT);

        $this->assertSame('10DE:2704-1462:5110-0000:09:00.0', $info->gpuId);
    }

    public function test_it_parses_key_value_attributes_in_order(): void
    {
        $info = (new GpuInfoParser)->parse(self::SAMPLE_OUTPUT);

        $this->assertSame('GeForce RTX 4080 (0x10DE:0x2704)', $info->attributes['GPU Model']);
        $this->assertSame('nvidia 570.124.04', $info->attributes['Driver Used']);
        $this->assertSame('16376 MiB', $info->attributes['VRAM Size']);
        $this->assertSame('9728', $info->attributes['Cuda Cores']);
        $this->assertSame('Enabled', $info->attributes['CPU Accessible VRAM']);

        $this->assertSame(
            ['GPU Model', 'Card Manufacturer', 'Card Model', 'Driver Used', 'VBIOS Version', 'VRAM Size', 'GPU Family', 'Cuda Cores', 'SM Count', 'ROP Count', 'VRAM Type', 'VRAM Manufacturer', 'L2 Cache', 'Resizeable bar', 'CPU Accessible VRAM'],
            array_keys($info->attributes)
        );
    }

    public function test_it_keeps_colons_inside_values(): void
    {
        $info = (new GpuInfoParser)->parse("Driver Used: nvidia\nSome Key: a: b: c");

        $this->assertSame('a: b: c', $info->attributes['Some Key']);
    }

    public function test_it_handles_empty_output(): void
    {
        $info = (new GpuInfoParser)->parse('');

        $this->assertTrue($info->isEmpty());
        $this->assertNull($info->gpuId);
    }
}
