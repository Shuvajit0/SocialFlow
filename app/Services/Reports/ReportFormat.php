<?php

namespace App\Services\Reports;

/**
 * Number formatting shared by the PDF report and the report email.
 */
final class ReportFormat
{
    public static function number(int|float|null $value): string
    {
        return $value === null ? '—' : number_format((float) $value);
    }

    public static function rate(?float $rate): string
    {
        return $rate === null ? '—' : number_format($rate * 100, 2).'%';
    }

    /**
     * @param  array{value: int|float|null, change: float|null, change_unit: string}  $kpi
     */
    public static function change(array $kpi): string
    {
        $change = $kpi['change'];

        if ($change === null) {
            return 'no comparison';
        }

        $sign = $change > 0 ? '+' : ($change < 0 ? '−' : '');

        return $kpi['change_unit'] === 'pp'
            ? $sign.number_format(abs($change), 2).' pp'
            : $sign.number_format(abs($change), 1).'%';
    }

    public static function kpiValue(string $key, array $kpi): string
    {
        return $key === 'engagement_rate' ? self::rate($kpi['value']) : self::number($kpi['value']);
    }

    /**
     * Background of a heatmap cell: white → indigo by the rate's position
     * between the lowest and highest rate; grey without enough data.
     */
    public static function heatColor(?float $rate, ?float $min, ?float $max): string
    {
        if ($rate === null || $min === null || $max === null) {
            return '#f3f4f6';
        }

        $t = $max > $min ? ($rate - $min) / ($max - $min) : 1.0;
        $mix = fn (int $from, int $to) => (int) round($from + ($to - $from) * (0.15 + 0.85 * $t));

        return sprintf('#%02x%02x%02x', $mix(0xEE, 0x43), $mix(0xF2, 0x38), $mix(0xFF, 0xCA));
    }

    public const KPI_LABELS = [
        'reach' => 'Reach',
        'impressions' => 'Impressions',
        'engagement_rate' => 'Engagement rate',
        'follower_growth' => 'Follower growth',
    ];
}
