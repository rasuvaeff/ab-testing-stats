<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests;

use Rasuvaeff\AbTesting\Stats\Comparison;
use Rasuvaeff\AbTesting\Stats\ConversionData;
use Rasuvaeff\AbTesting\Stats\Report;
use Rasuvaeff\AbTesting\Stats\TestAnalysis;
use Rasuvaeff\AbTesting\Stats\TestPlan;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(Report::class)]
#[Covers(Comparison::class)]
final class ReportTest
{
    public function listsOnlyTheVariantsThatBeatTheControl(): void
    {
        Assert::same($this->report(green: 400, red: 100, blue: 420)->betterThanControl(), ['green', 'blue']);
        Assert::same($this->report(green: 200, red: 205, blue: 100)->betterThanControl(), []);
    }

    public function survivesTheTripToJson(): void
    {
        $json = json_encode($this->report(green: 400, red: 100, blue: 205), flags: \JSON_THROW_ON_ERROR);

        Assert::json($json)->isObject()->hasKeys(['metric', 'sampleRatio', 'comparisons', 'plannedSizeReached', 'problems', 'revenue']);
        $decoded = json_decode($json, associative: true);
        Assert::same(array_column($decoded['comparisons'], column_key: 'outcome', index_key: 'variant'), [
            'green' => 'better_than_control',
            'red' => 'worse_than_control',
            'blue' => 'no_decision_yet',
        ]);
        Assert::same($decoded['comparisons']['blue']['reason'], 'interval_covers_zero');
    }

    private function report(int $green, int $red, int $blue): Report
    {
        $plan = new TestPlan(
            control: 'control',
            weights: ['control' => 1, 'green' => 1, 'red' => 1, 'blue' => 1],
            plannedParticipants: 40_000,
            decidingMetrics: ['orders'],
        );
        $analysis = new TestAnalysis(plan: $plan, assigned: array_fill_keys(array_keys($plan->weights), value: 10_000));

        return $analysis->conversion(metric: 'orders', variants: [
            new ConversionData(variant: 'control', participants: 10_000, converted: 200),
            new ConversionData(variant: 'green', participants: 10_000, converted: $green),
            new ConversionData(variant: 'red', participants: 10_000, converted: $red),
            new ConversionData(variant: 'blue', participants: 10_000, converted: $blue),
        ]);
    }
}
