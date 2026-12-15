<?php

use App\Services\Analytics\MetricMath;

it('computes the engagement rate as (likes + comments + shares) / reach', function () {
    expect(MetricMath::engagementRate(30, 15, 5, 1000))->toBe(0.05);
});

it('returns null, not 0, for the engagement rate when nothing was reached', function () {
    expect(MetricMath::engagementRate(0, 0, 0, 0))->toBeNull()
        ->and(MetricMath::engagementRate(3, 1, 0, 0))->toBeNull()
        ->and(MetricMath::engagementRate(0, 0, 0, 100))->toBe(0.0);
});

it('aggregates the rate as Σ engagements / Σ reach, not the average of post rates', function () {
    $rows = [
        ['likes' => 5, 'comments' => 0, 'shares' => 0, 'reach' => 10],         // 50%
        ['likes' => 150, 'comments' => 30, 'shares' => 20, 'reach' => 10_000], // 2%
    ];

    $rate = MetricMath::aggregateEngagementRate($rows);

    // 205 / 10,010 = 2.048%; the average of the two rates would be 26%.
    expect($rate)->toEqualWithDelta(0.02048, 0.00001)
        ->and($rate)->not->toEqualWithDelta(0.26, 0.01);
});

it('leaves posts without reach out of the aggregate rate', function () {
    $rows = [
        ['likes' => 9, 'comments' => 0, 'shares' => 0, 'reach' => 0],
        ['likes' => 10, 'comments' => 0, 'shares' => 0, 'reach' => 100],
    ];

    expect(MetricMath::aggregateEngagementRate($rows))->toBe(0.1)
        ->and(MetricMath::aggregateEngagementRate([['likes' => 4, 'comments' => 0, 'shares' => 0, 'reach' => 0]]))->toBeNull()
        ->and(MetricMath::aggregateEngagementRate([]))->toBeNull();
});

it('computes the relative % change against the previous period', function (int|float|null $current, int|float|null $previous, ?float $expected) {
    $change = MetricMath::percentChange($current, $previous);

    $expected === null
        ? expect($change)->toBeNull()
        : expect($change)->toEqualWithDelta($expected, 0.0001);
})->with([
    'up' => [150, 100, 50.0],
    'down' => [75, 100, -25.0],
    'unchanged' => [100, 100, 0.0],
    'to zero' => [0, 80, -100.0],
    'rates' => [0.03, 0.02, 50.0],
    'negative previous (follower loss)' => [10, -20, 150.0],
    'previous zero' => [100, 0, null],
    'previous missing' => [100, null, null],
    'current missing' => [null, 100, null],
]);

it('gives the change of a rate in percentage points', function () {
    expect(MetricMath::percentagePointChange(0.0357, 0.0352))->toEqualWithDelta(0.05, 1e-9)
        ->and(MetricMath::percentagePointChange(0.02, 0.03))->toEqualWithDelta(-1.0, 1e-9)
        // From 0% is still a defined change in points (unlike relative %).
        ->and(MetricMath::percentagePointChange(0.01, 0.0))->toEqualWithDelta(1.0, 1e-9)
        ->and(MetricMath::percentagePointChange(null, 0.02))->toBeNull()
        ->and(MetricMath::percentagePointChange(0.02, null))->toBeNull();
});
