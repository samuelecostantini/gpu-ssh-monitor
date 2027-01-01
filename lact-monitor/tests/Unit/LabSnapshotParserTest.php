<?php

namespace Tests\Unit;

use App\Data\LabActions;
use App\Data\LabSnapshot;
use App\Data\StrataStatus;
use App\Parsers\LabSnapshotParser;
use App\Parsers\StrataParser;
use PHPUnit\Framework\TestCase;

class LabSnapshotParserTest extends TestCase
{
    /** Trimmed from a real host: RX 7900 XTX, `lact` without a power line. */
    private const OUTPUT = <<<'OUTPUT'

        __HLC_SECTION uptime
        29797.12 400000.00

        __HLC_SECTION temps
        {
           "amdgpu-pci-0300":{"Adapter": "PCI adapter", "edge":{"temp1_input": 39.000}},
           "nvme-pci-0400":{"Adapter": "PCI adapter", "Composite":{"temp1_input": 34.850, "temp1_max": 81.850}, "Sensor 1":{"temp2_input": 34.850}},
           "k10temp-pci-00c3":{"Adapter": "PCI adapter", "Tctl":{"temp1_input": 50.750}},
           "nvme-pci-1200":{"Adapter": "PCI adapter", "Composite":{"temp1_input": 45.900}},
           "gigabyte_wmi-virtual-0":{"Adapter": "Virtual device", "temp2":{"temp2_input": 45.000}}
        }

        __HLC_SECTION gpus
        0: 1002:164E-1458:D000-0000:13:00.0 (Raphael) [Integrated]
        1: 1002:744C-1DA2:E471-0000:03:00.0 (AMD Radeon RX 7900 XTX) [Dedicated]

        __HLC_SECTION gpu_1
        GPU 1002:744C-1DA2:E471-0000:03:00.0:
        =====================================
        Temperatures: vrsoc: 43°C, mem: 62°C, edge: 38°C, junction: 48°C
        VRAM Usage: 13983/24560 MiB

        Sysfs Busy: 97
        Sysfs Power: 64000000 / 402000000

        __HLC_SECTION strata_status
        {"ok": true, "snapshot": {"sampled_at": 1100.5, "instance": {"boot_time": 1000, "state": "ready"}, "model": {"id": "inkling", "loaded": true, "context": 262144}, "work": {"active": 1, "queued": 2, "slots": [{"state": "generating", "held_tokens": 600, "generated": 12, "tok_s": 61.25}, {"state": "idle", "held_tokens": 26915}]}, "rates": {"answer_tok_s": null}, "recent": [{"time": 1090.2, "duration_s": 4.4, "finish": "stop", "prompt_tokens": 26608, "output_tokens": 308, "decode_ms": 4000}], "totals": {"requests": 19, "prompt_tokens": 373652, "output_tokens": 3226}}}

        __HLC_SECTION strata_launch
        {"ok": true, "running": [{"name": "sq-10-256k", "state": "ready"}]}
        sq-10-256k: ready at http://127.0.0.1:8080

        __HLC_SECTION strata_presets
        {"ok": true, "presets": [{"name": "SQ-10 256K", "family": "inkling", "model": "SQ-10", "context": 262144, "vision": "on", "api_key": "very-secret"}]}

        __HLC_SECTION opencode
        http://100.64.0.1:49374
        OUTPUT;

    private function snapshot(): LabSnapshot
    {
        return (new LabSnapshotParser)->parse(self::OUTPUT);
    }

    public function test_it_picks_the_dedicated_gpu_and_falls_back_to_sysfs_power(): void
    {
        $snapshot = $this->snapshot();
        $stats = $snapshot->primaryStats();

        $this->assertSame('AMD Radeon RX 7900 XTX', $snapshot->primaryGpu()?->name);
        $this->assertSame(64.0, $stats->powerUsageW);
        $this->assertSame(402.0, $stats->powerCapW);
        $this->assertSame(97, $stats->busyPercent);
        $this->assertSame(62.0, $stats->hottest());
        $this->assertSame(['junction', 'mem', 'edge', 'vrsoc'], array_keys($stats->orderedTemperatures()));
    }

    public function test_it_reads_nested_sensors_without_the_gpu_ones(): void
    {
        $this->assertSame(
            ['NVMe' => 34.9, 'CPU Tctl' => 50.8, 'NVMe 2' => 45.9, 'Board #2' => 45.0],
            $this->snapshot()->system->temps,
        );
    }

    public function test_it_reads_strata_telemetry_and_matches_the_running_preset(): void
    {
        $snapshot = $this->snapshot();
        $strata = $snapshot->strata;

        $this->assertSame(StrataStatus::GENERATING, $strata->state);
        $this->assertSame(61.3, $strata->tokensPerSecond);
        $this->assertSame(77.0, $strata->lastTokensPerSecond);
        $this->assertSame(100, $strata->uptimeSeconds);
        $this->assertSame(2, $strata->queued);
        $this->assertSame(26915, $strata->contextUsed());
        $this->assertSame($snapshot->presets[0]->slug(), $strata->launch);
        $this->assertSame('http://100.64.0.1:49374', $snapshot->openCodeUrl);
    }

    public function test_it_never_carries_the_presets_api_key(): void
    {
        $this->assertStringNotContainsString('very-secret', (string) json_encode($this->snapshot()->toArray()));
    }

    public function test_it_survives_the_json_round_trip_of_async_results(): void
    {
        $payload = json_decode((string) json_encode($this->snapshot()->toArray()), true);

        $this->assertEquals($this->snapshot(), LabSnapshot::fromArray($payload));
    }

    public function test_it_tells_apart_why_strata_does_not_answer(): void
    {
        $parser = new StrataParser;
        $unreachable = '{"ok": false, "error": {"code": 3}}';

        $this->assertSame(StrataStatus::MISSING, $parser->status(null, null)->state);
        $this->assertSame(StrataStatus::OFFLINE, $parser->status($unreachable, '{"running": []}')->state);
        $this->assertSame(StrataStatus::STARTING, $parser->status($unreachable, '{"running": [{"name": "x", "state": "starting"}]}')->state);
        $this->assertSame(StrataStatus::FAILED, $parser->status($unreachable, '{"running": [{"name": "x", "state": "failed"}]}')->state);
    }

    public function test_it_returns_an_empty_snapshot_for_unexpected_output(): void
    {
        $snapshot = (new LabSnapshotParser)->parse('command not found');

        $this->assertNull($snapshot->primaryGpu());
        $this->assertSame([], $snapshot->presets);
        $this->assertFalse($snapshot->strata->isInstalled());
    }

    public function test_it_quotes_preset_names_for_the_shell(): void
    {
        $this->assertSame(
            "strata launch --preset 'It'\\''s \$(big)' --no-tui --restart",
            LabActions::launchStrata("It's \$(big)", replace: true),
        );
    }
}
