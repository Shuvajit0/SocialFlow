<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

/**
 * Charts of the PDF report as inline SVG, built on the server from numbers
 * and dates only: no user-supplied text ever reaches this markup (the PDF
 * template prints it raw, everything else is escaped).
 */
class ReportCharts
{
    public const WIDTH = 680;

    public const HEIGHT = 180;

    /**
     * Daily reach as an area + line, with a few date ticks and a max label.
     *
     * @param  array<int, array{date: string, reach: int}>  $series
     */
    public static function trendSvg(array $series): string
    {
        $w = self::WIDTH;
        $h = self::HEIGHT;
        $padL = 48;
        $padR = 12;
        $padT = 10;
        $padB = 24;
        $plotW = $w - $padL - $padR;
        $plotH = $h - $padT - $padB;

        $values = array_map(fn (array $p) => max(0, (int) $p['reach']), $series);
        $count = count($values);
        $max = max(1, ...($values ?: [0]));

        $x = fn (int $i) => $padL + ($count <= 1 ? $plotW / 2 : $i * $plotW / ($count - 1));
        $y = fn (int $v) => $padT + $plotH - ($v / $max) * $plotH;

        $points = [];

        foreach ($values as $i => $v) {
            $points[] = sprintf('%.1f,%.1f', $x($i), $y($v));
        }

        $svg = sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" role="img" aria-label="Reach per day">', $w, $h, $w, $h);

        // Grid: 0, ½ max, max.
        foreach ([0, 0.5, 1] as $f) {
            $gy = $padT + $plotH - $f * $plotH;
            $svg .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="#e5e7eb" stroke-width="1"/>', $padL, $gy, $w - $padR, $gy);
            $svg .= sprintf('<text x="%d" y="%.1f" font-size="9" fill="#6b7280" text-anchor="end">%s</text>', $padL - 6, $gy + 3, e(self::compact((int) round($f * $max))));
        }

        if ($points !== []) {
            $area = sprintf('%.1f,%.1f ', $x(0), $padT + $plotH).implode(' ', $points).sprintf(' %.1f,%.1f', $x($count - 1), $padT + $plotH);
            $svg .= '<polygon points="'.$area.'" fill="#6366f1" fill-opacity="0.12"/>';
            $svg .= '<polyline points="'.implode(' ', $points).'" fill="none" stroke="#4f46e5" stroke-width="2" stroke-linejoin="round"/>';
        }

        // Up to 6 evenly spaced date ticks, always including the last day.
        $ticks = $count <= 6 ? range(0, max(0, $count - 1)) : array_unique([...array_map(fn ($k) => (int) round($k * ($count - 1) / 5), range(0, 5))]);

        foreach ($ticks as $i) {
            if (! isset($series[$i])) {
                continue;
            }

            $label = CarbonImmutable::parse($series[$i]['date'])->format('M j');
            $anchor = $i === 0 ? 'start' : ($i === $count - 1 ? 'end' : 'middle');
            $svg .= sprintf('<text x="%.1f" y="%d" font-size="9" fill="#6b7280" text-anchor="%s">%s</text>', $x($i), $h - 6, $anchor, e($label));
        }

        return $svg.'</svg>';
    }

    public static function compact(int $n): string
    {
        return match (true) {
            $n >= 1_000_000 => rtrim(rtrim(number_format($n / 1_000_000, 1), '0'), '.').'M',
            $n >= 1_000 => rtrim(rtrim(number_format($n / 1_000, 1), '0'), '.').'K',
            default => (string) $n,
        };
    }
}
