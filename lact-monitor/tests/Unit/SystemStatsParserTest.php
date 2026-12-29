<?php

namespace Tests\Unit;

use App\Parsers\SystemStatsParser;
use PHPUnit\Framework\TestCase;

class SystemStatsParserTest extends TestCase
{
    private const SAMPLE_OUTPUT = <<<'OUTPUT'
        __HLC_SECTION cpu1
        cpu  100 0 50 800 50 0 0 0
        cpu0 50 0 25 400 25 0 0 0
        cpu1 50 0 25 400 25 0 0 0
        __HLC_SECTION cpu2
        cpu  300 0 150 1600 100 0 0 0
        cpu0 150 0 75 800 50 0 0 0
        cpu1 150 0 75 800 50 0 0 0
        __HLC_SECTION load
        2.50 1.75 1.25 3/456 789
        __HLC_SECTION mem
              total        used        free      shared  buff/cache   available
        Mem:      32838217728    8534659072    1234567890           0    4567890123   22000000000
        Swap:             0           0           0
        __HLC_SECTION temps
        {"k10temp-pci-00ab": {"adapter": "PCI", "temp1_input": 45.5, "temp1_label": "Tctl", "temp2_input": 38.2, "temp2_label": "Tdie"}}
        OUTPUT;

    public function test_it_computes_cpu_usage_from_two_stat_samples(): void
    {
        // Aggregate row: 300/1150 busy jiffies over the interval → 26.1%.
        $stats = (new SystemStatsParser)->parse(self::SAMPLE_OUTPUT);

        $this->assertEqualsWithDelta(26.1, $stats->cpuUsagePercent, 0.01);
        $this->assertSame([0 => 26.1, 1 => 26.1], $stats->perCoreUsage);
    }

    public function test_it_parses_load_average_memory_and_sensor_readings(): void
    {
        $stats = (new SystemStatsParser)->parse(self::SAMPLE_OUTPUT);

        $this->assertSame([2.5, 1.75, 1.25], $stats->loadAvg);
        $this->assertSame(32838217728, $stats->memTotalBytes);
        $this->assertSame(8534659072, $stats->memUsedBytes);
        $this->assertSame(22000000000, $stats->memAvailableBytes);
        $this->assertSame(0, $stats->swapTotalBytes);
        $this->assertSame(0, $stats->swapUsedBytes);
        $this->assertSame(['Tctl' => 45.5, 'Tdie' => 38.2], $stats->temps);
        $this->assertEqualsWithDelta(0.2599, $stats->memoryRatio(), 0.0001);
    }

    public function test_it_falls_back_to_thermal_zones_when_sensors_json_is_missing(): void
    {
        $output = <<<'OUTPUT'
            __HLC_SECTION cpu1
            cpu  10 0 5 80 5 0 0 0
            __HLC_SECTION cpu2
            cpu  20 0 10 160 10 0 0 0
            __HLC_SECTION load
            0.10 0.20 0.30 1/2 3
            __HLC_SECTION mem
            Mem:  16000000000 4000000000 2000000000 0 1000000000 11000000000
            Swap:        0        0        0
            __HLC_SECTION temps
            x86_pkg_temp 52000
            acpitz 41500
            OUTPUT;

        $stats = (new SystemStatsParser)->parse($output);

        $this->assertSame(['x86_pkg_temp' => 52.0, 'acpitz' => 41.5], $stats->temps);
        // 85 of 100 jiffies busy over the interval → 15.0%.
        $this->assertEqualsWithDelta(15.0, $stats->cpuUsagePercent, 0.01);
    }

    public function test_it_returns_empty_stats_for_output_without_sections(): void
    {
        $stats = (new SystemStatsParser)->parse('');

        $this->assertNull($stats->cpuUsagePercent);
        $this->assertSame([], $stats->perCoreUsage);
        $this->assertNull($stats->loadAvg);
        $this->assertNull($stats->memTotalBytes);
        $this->assertSame([], $stats->temps);
    }
}
