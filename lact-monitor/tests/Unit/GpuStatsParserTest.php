<?php

namespace Tests\Unit;

use App\Parsers\GpuStatsParser;
use PHPUnit\Framework\TestCase;

class GpuStatsParserTest extends TestCase
{
    private const NVIDIA_OUTPUT = <<<'OUTPUT'
        GPU 10DE:2704-1462:5110-0000:09:00.0:
        =====================================
        GPU Clockspeed: 2610 MHz
        VRAM Clockspeed: 11000 MHz
        GPU Voltage: 1050 mV
        Power Usage: 85.3/320 W
        Temperatures: edge: 55°C, hot spot: 63°C, memory: 58°C
        VRAM Usage: 8123/16384 MiB
        Throttling: No
        Fan Speed: 45% (1200 RPM)
        Fan Control Mode: Automatic
        OUTPUT;

    private const AMD_OUTPUT = <<<'OUTPUT'
        GPU 1002:1636-1DA2:E361-0000:0a:00.0:
        =====================================
        GPU Clockspeed: 2486 MHz
        VRAM Clockspeed: 2000 MHz
        Power Usage: 96.5/240 W
        Power Sensor 12V-High: 12.3 W
        Power Sensor MISC1: 4.1 W
        Temperatures: edge: 58°C, junction: 66°C, vram: 62°C
        VRAM Usage: 2048/12288 MiB
        Throttling: No
        Fan Speed: 38% (1500 RPM)
        Fan Control Mode: Curve
        OUTPUT;

    public function test_it_parses_full_nvidia_stats(): void
    {
        $stats = (new GpuStatsParser)->parse(self::NVIDIA_OUTPUT);

        $this->assertSame(2610, $stats->gpuClockMhz);
        $this->assertSame(11000, $stats->vramClockMhz);
        $this->assertSame(1050, $stats->gpuVoltageMv);
        $this->assertSame(85.3, $stats->powerUsageW);
        $this->assertSame(320.0, $stats->powerCapW);
        $this->assertSame(['edge' => 55, 'hot spot' => 63, 'memory' => 58], $stats->temperatures);
        $this->assertSame(8123, $stats->vramUsedMiB);
        $this->assertSame(16384, $stats->vramTotalMiB);
        $this->assertSame('No', $stats->throttling);
        $this->assertFalse($stats->isThrottled());
        $this->assertSame(45.0, $stats->fanSpeedPercent);
        $this->assertSame(1200, $stats->fanSpeedRpm);
        $this->assertSame('Automatic', $stats->fanControlMode);
        $this->assertFalse($stats->isEmpty());
    }

    public function test_it_parses_power_sensors(): void
    {
        $stats = (new GpuStatsParser)->parse(self::AMD_OUTPUT);

        $this->assertSame(['12V-High' => 12.3, 'MISC1' => 4.1], $stats->powerSensors);
        $this->assertSame(96.5, $stats->powerUsageW);
        $this->assertNull($stats->gpuVoltageMv);
    }

    public function test_it_detects_throttling(): void
    {
        $stats = (new GpuStatsParser)->parse("GPU 0:\nThrottling: SwPower(cap), SwClockExp(hot spot)");

        $this->assertSame('SwPower(cap), SwClockExp(hot spot)', $stats->throttling);
        $this->assertTrue($stats->isThrottled());
    }

    public function test_it_parses_fan_speed_without_rpm(): void
    {
        $stats = (new GpuStatsParser)->parse('Fan Speed: 100%');

        $this->assertSame(100.0, $stats->fanSpeedPercent);
        $this->assertNull($stats->fanSpeedRpm);
    }

    public function test_older_lact_versions_may_report_fewer_lines(): void
    {
        $stats = (new GpuStatsParser)->parse("GPU 0:\n================\nGPU Clockspeed: 850 MHz");

        $this->assertSame(850, $stats->gpuClockMhz);
        $this->assertNull($stats->powerUsageW);
        $this->assertSame([], $stats->temperatures);
    }

    public function test_it_parses_empty_output(): void
    {
        $stats = (new GpuStatsParser)->parse('');

        $this->assertTrue($stats->isEmpty());
    }
}
