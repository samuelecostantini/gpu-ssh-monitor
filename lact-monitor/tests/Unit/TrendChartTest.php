<?php

namespace Tests\Unit;

use App\NativeComponents\TrendChart;
use PHPUnit\Framework\TestCase;

class TrendChartTest extends TestCase
{
    /**
     * @return array<int, array{name: string, color: string, points: array<int, array{t: int, v: float}>}>
     */
    private function twoSensorSeries(): array
    {
        $base = 1700000000;

        return [
            [
                'name' => 'Edge',
                'color' => '#F59E0B',
                'points' => [
                    ['t' => $base, 'v' => 50.0],
                    ['t' => $base + 3, 'v' => 55.0],
                    ['t' => $base + 6, 'v' => 60.0],
                ],
            ],
            [
                'name' => 'Junction',
                'color' => '#EF4444',
                'points' => [
                    ['t' => $base, 'v' => 60.0],
                    ['t' => $base + 3, 'v' => 65.0],
                    ['t' => $base + 6, 'v' => 70.0],
                ],
            ],
        ];
    }

    public function test_it_draws_one_polyline_per_series(): void
    {
        $svg = TrendChart::svg($this->twoSensorSeries(), '°C');

        $this->assertStringContainsString('<polyline', $svg);
        $this->assertSame(2, substr_count($svg, '<polyline'));
        $this->assertStringContainsString('stroke="#F59E0B"', $svg);
        $this->assertStringContainsString('stroke="#EF4444"', $svg);
    }

    public function test_it_renders_the_legend_with_latest_values(): void
    {
        $svg = TrendChart::svg($this->twoSensorSeries(), '°C');

        $this->assertStringContainsString('>Edge', $svg);
        $this->assertStringContainsString('>Junction', $svg);
        $this->assertStringContainsString('60°C', $svg);
        $this->assertStringContainsString('70°C', $svg);
    }

    public function test_it_returns_an_empty_string_without_points(): void
    {
        $this->assertSame('', TrendChart::svg([], '°C'));
        $this->assertSame('', TrendChart::svg([
            ['name' => 'Edge', 'color' => '#F59E0B', 'points' => []],
        ], '°C'));
        $this->assertSame('', TrendChart::document([], '°C'));
    }

    public function test_it_escapes_series_names(): void
    {
        $svg = TrendChart::svg([[
            'name' => '<script>alert("x")</script>',
            'color' => '#F59E0B',
            'points' => [['t' => 1700000000, 'v' => 42.0]],
        ]]);

        $this->assertStringNotContainsString('<script>', $svg);
        $this->assertStringContainsString('&lt;script&gt;', $svg);
    }

    public function test_it_handles_a_single_sample_without_dividing_by_zero(): void
    {
        $svg = TrendChart::svg([[
            'name' => 'Edge',
            'color' => '#F59E0B',
            'points' => [['t' => 1700000000, 'v' => 42.0]],
        ]], '°C');

        $this->assertStringContainsString('<polyline points="', $svg);
        $this->assertStringNotContainsString('NaN', $svg);
        $this->assertStringNotContainsString('INF', $svg);
    }

    public function test_it_handles_identical_timestamps(): void
    {
        $svg = TrendChart::svg([[
            'name' => 'Edge',
            'color' => '#F59E0B',
            'points' => [
                ['t' => 1700000000, 'v' => 40.0],
                ['t' => 1700000000, 'v' => 45.0],
            ],
        ]]);

        $this->assertStringContainsString('<polyline', $svg);
        $this->assertStringNotContainsString('NaN', $svg);
    }

    public function test_the_document_wraps_the_svg_in_a_transparent_page(): void
    {
        $document = TrendChart::document($this->twoSensorSeries(), '°C');

        $this->assertStringStartsWith('<!DOCTYPE html>', $document);
        $this->assertStringContainsString('background:transparent', $document);
        $this->assertStringContainsString('<svg', $document);
    }
}
