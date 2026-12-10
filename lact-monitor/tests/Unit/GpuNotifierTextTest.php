<?php

namespace Tests\Unit;

use App\Data\GpuStats;
use App\Services\GpuNotifier;
use PHPUnit\Framework\TestCase;

class GpuNotifierTextTest extends TestCase
{
    public function test_collapsed_text_with_all_segments(): void
    {
        $notifier = new GpuNotifier;

        $stats = new GpuStats(
            vramUsedMiB: 8192,
            vramTotalMiB: 16384,
            temperatures: ['gpu' => 75],
            fanSpeedPercent: 60
        );

        $result = $notifier->collapsedText($stats);
        // The fan speed is formatted as a whole-number percentage
        $this->assertEquals('8.0/16.0 GiB · 75 °C · Fan 60 %', $result);
    }

    public function test_collapsed_text_with_vram_only(): void
    {
        $notifier = new GpuNotifier;

        $stats = new GpuStats(
            vramUsedMiB: 4096,
            vramTotalMiB: 8192,
            temperatures: [],
            fanSpeedPercent: null
        );

        $result = $notifier->collapsedText($stats);
        $this->assertEquals('4.0/8.0 GiB', $result);
    }

    public function test_collapsed_text_with_temp_only(): void
    {
        $notifier = new GpuNotifier;

        $stats = new GpuStats(
            vramUsedMiB: null,
            vramTotalMiB: null,
            temperatures: ['gpu' => 85],
            fanSpeedPercent: null
        );

        $result = $notifier->collapsedText($stats);
        $this->assertEquals('85 °C', $result);
    }

    public function test_collapsed_text_with_fan_only(): void
    {
        $notifier = new GpuNotifier;

        $stats = new GpuStats(
            vramUsedMiB: null,
            vramTotalMiB: null,
            temperatures: [],
            fanSpeedPercent: 45
        );

        $result = $notifier->collapsedText($stats);
        $this->assertEquals('Fan 45 %', $result);
    }

    public function test_collapsed_text_empty(): void
    {
        $notifier = new GpuNotifier;

        $stats = new GpuStats(
            vramUsedMiB: null,
            vramTotalMiB: null,
            temperatures: [],
            fanSpeedPercent: null
        );

        $result = $notifier->collapsedText($stats);
        $this->assertEquals('', $result);
    }

    public function test_expanded_text_with_updated_at(): void
    {
        $notifier = new GpuNotifier;

        $stats = new GpuStats(
            temperatures: ['gpu' => 75, 'memory' => 80],
            gpuClockMhz: 1500,
            vramClockMhz: 6000,
            gpuVoltageMv: 1200,
            powerUsageW: 150.5,
            powerCapW: 200.0,
            powerSensors: ['gpu' => 145.2],
            throttling: 'None',
            fanSpeedPercent: 60,
            fanSpeedRpm: 3200,
            fanControlMode: 'Auto'
        );

        $result = $notifier->expandedText($stats, '14:30:45');
        $expected = "gpu: 75 °C\nmemory: 80 °C\nGPU clock: 1500 MHz\nVRAM clock: 6000 MHz\nVoltage: 1200 mV\nPower: 150.5 / 200 cap\ngpu: 145.2\nThrottling: None\nFan: 60 %\nFan speed: 3200 RPM\nFan control: Auto\nUpdated 14:30:45";
        $this->assertEquals($expected, $result);
    }

    public function test_expanded_text_without_updated_at(): void
    {
        $notifier = new GpuNotifier;

        $stats = new GpuStats(
            temperatures: ['gpu' => 75],
            gpuClockMhz: 1500,
            vramClockMhz: null,
            gpuVoltageMv: null,
            powerUsageW: 150.5,
            powerCapW: null,
            powerSensors: [],
            throttling: 'None',
            fanSpeedPercent: null,
            fanSpeedRpm: null,
            fanControlMode: null
        );

        $result = $notifier->expandedText($stats, '');
        $expected = "gpu: 75 °C\nGPU clock: 1500 MHz\nPower: 150.5\nThrottling: None";
        $this->assertEquals($expected, $result);
    }
}
