<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests;

use Rasuvaeff\AbTesting\Stats\ConversionData;
use Rasuvaeff\AbTesting\Stats\Report;
use Rasuvaeff\AbTesting\Stats\RevenueData;
use Rasuvaeff\AbTesting\Stats\TestAnalysis;
use Rasuvaeff\AbTesting\Stats\TestPlan;
use Rasuvaeff\AbTesting\Stats\Tests\Support\Reference;
use Testo\Assert;
use Testo\Codecov\CoversNothing;
use Testo\Test;

/**
 * The full simulation runs in NumPy (tools/simulate.py). Its measurements describe this package only if
 * both make the same decisions, so 120 simulated tests are replayed here look by look.
 */
#[Test]
#[CoversNothing]
final class ReplayTest
{
    public function decidesLikeTheSimulation(): void
    {
        $seen = [];

        foreach (Reference::read('looks.json')['tests'] as $test) {
            foreach ($test['looks'] as $look) {
                $report = $this->report($test, $look);

                Reference::assertClose(actual: $report->sampleRatio->pValue, expected: $look['splitPValue'], tolerance: 1e-9);

                foreach ($look['decisions'] as $index => $expected) {
                    $comparison = $report->comparisons['v' . ($index + 1)];
                    $seen[] = $comparison->outcome->value;

                    Assert::same($comparison->outcome->value, $expected['outcome']);
                    Assert::same($comparison->difference === null, $expected['lower'] === null);

                    if ($comparison->difference !== null) {
                        Reference::assertClose(actual: $comparison->difference->lower, expected: $expected['lower'], tolerance: 1e-9);
                        Reference::assertClose(actual: $comparison->difference->upper, expected: $expected['upper'], tolerance: 1e-9);
                    }
                }
            }
        }

        Assert::same(\count(array_unique($seen)), 4);
        Assert::true(\count($seen) > 900);
    }

    /**
     * @param array<string, mixed> $test
     * @param array<string, mixed> $look
     */
    private function report(array $test, array $look): Report
    {
        $names = array_map(static fn(int $index): string => 'v' . $index, array_keys($test['weights']));
        $plan = new TestPlan(
            control: 'v0',
            weights: array_combine($names, $test['weights']),
            plannedParticipants: $test['planned'],
            decidingMetrics: ['metric'],
        );
        $analysis = new TestAnalysis(plan: $plan, assigned: array_combine($names, $look['participants']));

        if ($test['metric'] === 'conversion') {
            return $analysis->conversion(metric: 'metric', variants: array_map(
                static fn(string $name, int $participants, int $converted): ConversionData => new ConversionData($name, $participants, $converted),
                $names,
                $look['participants'],
                $look['sums'],
            ));
        }

        return $analysis->revenue(metric: 'metric', variants: array_map(
            // the simulation has no orders, one per participant keeps the sums possible
            static fn(string $name, int $participants, int $net, float $squares): RevenueData => new RevenueData(
                variant: $name,
                participants: $participants,
                gross: $net,
                refunds: 0,
                net: $net,
                netSquares: $squares,
                orders: $participants,
                orderSquares: $participants,
                netOrderProducts: $net,
            ),
            $names,
            $look['participants'],
            $look['sums'],
            $look['squares'],
        ), problems: []);
    }
}
