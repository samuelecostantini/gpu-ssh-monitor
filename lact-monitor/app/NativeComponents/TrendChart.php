<?php

namespace App\NativeComponents;

use Illuminate\View\View;
use Native\Mobile\Edge\NativeComponent;

/**
 * Time-series line chart for rolling samples, rendered as a server-side
 * SVG inside a `native:webview`.
 *
 * The webview reloads whenever its `html` prop changes, so every poll
 * cycle refreshes the chart without JavaScript. Each series (e.g. the
 * EDGE / JUNCTION temperature sensors) draws one polyline on a shared
 * time axis; samples carry a unix timestamp and a value, and the y axis
 * auto-scales to "nice" tick steps.
 */
class TrendChart extends NativeComponent
{
    public string $label = '';

    public ?string $unit = null;

    /**
     * One entry per line on the chart.
     *
     * @var array<int, array{name: string, color: string, points: array<int, array{t: int, v: float}>}>
     */
    public array $series = [];

    /** Tailwind spacing step for the webview height — `h-40` is 160dp. */
    public string $height = '40';

    public function render(): View
    {
        return view('native.trend-chart');
    }

    /**
     * Full HTML document for the webview `html` prop: transparent page
     * with a full-bleed SVG, so the card surface shows through.
     *
     * @param  array<int, array{name: string, color: string, points: array<int, array{t: int, v: float}>}>  $series
     */
    public static function document(array $series, ?string $unit = null): string
    {
        $svg = self::svg($series, $unit);

        if ($svg === '') {
            return '';
        }

        return '<!DOCTYPE html><html><head>'
            .'<meta charset="utf-8">'
            .'<meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<style>html,body{margin:0;padding:0;background:transparent;overflow:hidden}svg{display:block;width:100%;height:100%}</style>'
            .'</head><body>'.$svg.'</body></html>';
    }

    /**
     * Standalone SVG markup: legend row, y grid with labels, one polyline
     * (plus an end dot) per series, and the wall-clock window on the
     * x axis.
     *
     * @param  array<int, array{name: string, color: string, points: array<int, array{t: int, v: float}>}>  $series
     */
    public static function svg(array $series, ?string $unit = null): string
    {
        $series = array_values(array_filter(
            $series,
            static fn (array $entry): bool => ($entry['points'] ?? []) !== [],
        ));

        if ($series === []) {
            return '';
        }

        // Canvas geometry, in viewBox units.
        $width = 320;
        $height = 150;
        $legendY = 10;
        $plotTop = 26;
        $plotBottom = 126;
        $axisY = 142;
        $plotLeft = 30;
        $plotRight = $width - 8;

        $values = [];
        $timestamps = [];

        foreach ($series as $entry) {
            foreach ($entry['points'] as $point) {
                $values[] = (float) $point['v'];
                $timestamps[] = (int) $point['t'];
            }
        }

        [$yMin, $yMax, $step] = self::yDomain($values);
        $tMin = min($timestamps);
        $tMax = max($timestamps);

        $yFor = static function (float $value) use ($yMin, $yMax, $plotTop, $plotBottom): float {
            $ratio = ($value - $yMin) / ($yMax - $yMin);

            return round($plotBottom - $ratio * ($plotBottom - $plotTop), 1);
        };

        $xFor = static function (int $time, int $index, int $count) use ($tMin, $tMax, $plotLeft, $plotRight): float {
            if ($tMax <= $tMin) {
                // All samples share a timestamp (fast test loops, cold
                // start): spread them evenly instead of dividing by zero.
                return $count > 1
                    ? round($plotLeft + $index / ($count - 1) * ($plotRight - $plotLeft), 1)
                    : round(($plotLeft + $plotRight) / 2, 1);
            }

            return round($plotLeft + ($time - $tMin) / ($tMax - $tMin) * ($plotRight - $plotLeft), 1);
        };

        $grid = '#9CA3AF';
        $out = [
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$width.' '.$height.'" preserveAspectRatio="xMidYMid meet" font-family="sans-serif">',
            self::legend($series, $unit, $width, $legendY),
        ];

        // Horizontal grid lines with y-axis labels.
        $tickCount = (int) round(($yMax - $yMin) / $step);

        for ($i = 0; $i <= $tickCount; $i++) {
            $tick = $yMin + $i * $step;
            $y = $yFor($tick);

            $out[] = '<line x1="'.$plotLeft.'" y1="'.$y.'" x2="'.$plotRight.'" y2="'.$y.'" stroke="'.$grid.'" stroke-opacity="0.18"/>';
            $out[] = '<text x="'.($plotLeft - 4).'" y="'.($y + 3).'" text-anchor="end" font-size="9" fill="'.$grid.'">'.self::formatTick($tick, $step).'</text>';
        }

        // Wall-clock window on the x axis.
        $out[] = '<text x="'.$plotLeft.'" y="'.$axisY.'" text-anchor="start" font-size="8" fill="'.$grid.'">'.date('H:i:s', $tMin).'</text>';
        $out[] = '<text x="'.$plotRight.'" y="'.$axisY.'" text-anchor="end" font-size="8" fill="'.$grid.'">'.date('H:i:s', $tMax).'</text>';

        // One polyline plus an end dot per series.
        foreach ($series as $entry) {
            $points = $entry['points'];
            $count = count($points);
            $color = self::escape($entry['color']);
            $coords = [];

            foreach ($points as $index => $point) {
                $coords[] = $xFor((int) $point['t'], $index, $count).','.$yFor((float) $point['v']);
            }

            $out[] = '<polyline points="'.implode(' ', $coords).'" fill="none" stroke="'.$color.'" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>';

            $last = $points[$count - 1];
            $out[] = '<circle cx="'.$xFor((int) $last['t'], $count - 1, $count).'" cy="'.$yFor((float) $last['v']).'" r="2.5" fill="'.$color.'"/>';
        }

        $out[] = '</svg>';

        return implode('', $out);
    }

    /**
     * @param  array<int, float>  $values
     * @return array{0: float, 1: float, 2: float} lower bound, upper bound, tick step
     */
    private static function yDomain(array $values): array
    {
        $min = min($values);
        $max = max($values);

        if ($max - $min < 0.000001) {
            // Flat series: open a window around it so the line sits
            // mid-chart instead of hugging an edge.
            $pad = max(2.5, abs($max) * 0.1);
        } else {
            $pad = ($max - $min) * 0.08;
        }

        $min -= $pad;
        $max += $pad;

        $step = self::niceStep(($max - $min) / 3);

        return [floor($min / $step) * $step, ceil($max / $step) * $step, $step];
    }

    private static function niceStep(float $rough): float
    {
        if ($rough <= 0) {
            return 1.0;
        }

        $power = 10 ** floor(log10($rough));
        $fraction = $rough / $power;

        $multiplier = match (true) {
            $fraction <= 1 => 1,
            $fraction <= 2 => 2,
            $fraction <= 5 => 5,
            default => 10,
        };

        return $multiplier * $power;
    }

    /**
     * @param  array<int, array{name: string, color: string, points: array<int, array{t: int, v: float}>}>  $series
     */
    private static function legend(array $series, ?string $unit, int $width, float $y): string
    {
        $entries = [];

        foreach ($series as $entry) {
            $points = $entry['points'];
            $latest = $points[count($points) - 1];
            $value = self::formatValue((float) $latest['v']).($unit ?? '');

            $entries[] = [
                'name' => self::escape($entry['name']),
                'color' => self::escape($entry['color']),
                'value' => self::escape($value),
            ];
        }

        // Shrink the type just enough to keep every entry on one row.
        $charWidth = 5.4;
        $total = 0.0;

        foreach ($entries as $entry) {
            $total += 12 + (mb_strlen($entry['name']) + mb_strlen($entry['value']) + 1) * $charWidth + 16;
        }

        $fontSize = 9.0;

        if ($total > $width - 4) {
            $fontSize = round(9 * ($width - 4) / $total, 1);
            $charWidth *= $fontSize / 9;
        }

        $out = [];
        $x = 2.0;

        foreach ($entries as $entry) {
            $out[] = '<circle cx="'.round($x + 3, 1).'" cy="'.$y.'" r="3" fill="'.$entry['color'].'"/>';
            $out[] = '<text x="'.round($x + 9, 1).'" y="'.($y + 3).'" font-size="'.$fontSize.'" fill="#9CA3AF">'
                .$entry['name'].' <tspan fill="'.$entry['color'].'" font-weight="600">'.$entry['value'].'</tspan></text>';

            $x += 9 + (mb_strlen($entry['name']) + mb_strlen($entry['value']) + 1) * $charWidth + 16;
        }

        return implode('', $out);
    }

    private static function formatValue(float $value): string
    {
        return $value == floor($value) ? (string) round($value) : number_format($value, 1);
    }

    private static function formatTick(float $tick, float $step): string
    {
        return $step >= 1 ? (string) round($tick) : number_format($tick, 1);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
