<?php

namespace App\Services\Insights;

use App\Dto\Insights\TargetTrackerData;
use Illuminate\Support\Collection;

class TargetTrackerCalculator
{
    /**
     * A current price of 0 means no listing is in stock: the progress and the
     * gap are then 0, and only the history (hits) is reported.
     *
     * @param  Collection<string, float>  $series
     */
    public function calculate(Collection $series, float $current, ?float $target): ?TargetTrackerData
    {
        if ($target === null || $target <= 0 || $series->isEmpty()) {
            return null;
        }

        $high = (float) $series->max();
        $range = $high - $target;

        $hasCurrent = $current > 0;
        $progress = match (true) {
            ! $hasCurrent => 0,
            $range > 0 => (int) round(max(0, min(1, ($high - $current) / $range)) * 100),
            default => $current <= $target ? 100 : 0,
        };

        $hits = $series->filter(fn ($v): bool => (float) $v <= $target);

        return new TargetTrackerData(
            target: $target,
            current: $current,
            gap: $hasCurrent ? round($current - $target, 2) : 0.0,
            progressPercent: $progress,
            hitCount: $hits->count(),
            hitPercent: (int) round($hits->count() / $series->count() * 100),
            lastHitDate: $hits->keys()->last(),
        );
    }
}
