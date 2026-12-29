<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Benchmarks;

use Rasuvaeff\AbTesting\Stats\ConversionData;
use Rasuvaeff\AbTesting\Stats\Report;
use Rasuvaeff\AbTesting\Stats\TestAnalysis;
use Rasuvaeff\AbTesting\Stats\TestPlan;
use Testo\Bench;

final class TestAnalysisBench
{
    /**
     * Sizing a plan, with one look at one metric for comparison. Testo expects the first one to be the fastest.
     */
    #[Bench(
        callables: [
            'look' => [self::class, 'look'],
        ],
        calls: 5_000,
        iterations: 10,
    )]
    public static function plan(): TestPlan
    {
        return TestPlan::forConversion(
            control: 'control',
            weights: ['control' => 1, 'green' => 1, 'red' => 1],
            decidingMetrics: ['orders'],
            baselineRate: 0.03,
            minimalLift: 0.1,
        );
    }

    public static function look(): Report
    {
        $plan = new TestPlan(
            control: 'control',
            weights: ['control' => 1, 'green' => 1, 'red' => 1],
            plannedParticipants: 300_000,
            decidingMetrics: ['orders'],
        );

        return (new TestAnalysis(plan: $plan, assigned: ['control' => 90_000, 'green' => 90_100, 'red' => 89_900]))
            ->conversion(metric: 'orders', variants: [
                new ConversionData(variant: 'control', participants: 90_000, converted: 2_700),
                new ConversionData(variant: 'green', participants: 90_100, converted: 2_900),
                new ConversionData(variant: 'red', participants: 89_900, converted: 2_650),
            ]);
    }
}
