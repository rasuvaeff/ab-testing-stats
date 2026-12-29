<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests;

use Rasuvaeff\AbTesting\Stats\ConversionData;
use Rasuvaeff\AbTesting\Stats\Outcome;
use Rasuvaeff\AbTesting\Stats\RevenueData;
use Rasuvaeff\AbTesting\Stats\TestAnalysis;
use Rasuvaeff\AbTesting\Stats\TestPlan;
use Rasuvaeff\AbTesting\Stats\Tests\Support\SimulatedVisitors;
use Testo\Assert;
use Testo\Codecov\CoversNothing;
use Testo\Data\DataProvider;
use Testo\Test;

/**
 * Short seeded version of tools/simulate.py: identical variants, a look every day until the planned end.
 */
#[Test]
#[CoversNothing]
final class SimulationTest
{
    private const int DAYS = 21;

    /**
     * @param non-empty-list<int> $weights
     */
    #[DataProvider('conversionProvider')]
    public function rarelyCallsIdenticalVariantsDifferent(array $weights, float $rate, int $daily): void
    {
        $tests = 400;
        $visitors = new SimulatedVisitors(seed: 20261229);
        $plan = $this->plan($weights, $daily);
        $false = 0;
        $falseWithoutCorrection = 0;

        for ($test = 0; $test < $tests; ++$test) {
            $participants = array_fill_keys(array_keys($plan->weights), value: 0);
            $converted = $participants;
            $called = false;
            $calledWithoutCorrection = false;

            for ($day = 0; $day < self::DAYS; ++$day) {
                foreach ($plan->weights as $variant => $weight) {
                    $participants[$variant] += $daily * $weight;
                    $converted[$variant] += $visitors->converted($daily * $weight, $rate);
                }

                $report = (new TestAnalysis(plan: $plan, assigned: $participants))->conversion(metric: 'metric', variants: array_map(
                    static fn(string $name): ConversionData => new ConversionData($name, $participants[$name], $converted[$name]),
                    array_keys($plan->weights),
                ));

                foreach ($report->comparisons as $variant => $comparison) {
                    $called = $called || $comparison->outcome !== Outcome::NoDecisionYet;
                    $deviation = sqrt(
                        $comparison->controlValue * (1.0 - $comparison->controlValue) / $participants['v0']
                        + $comparison->variantValue * (1.0 - $comparison->variantValue) / $participants[$variant],
                    );
                    $calledWithoutCorrection = $calledWithoutCorrection
                        || abs($comparison->variantValue - $comparison->controlValue) > 1.96 * $deviation;
                }
            }

            $false += (int) $called;
            $falseWithoutCorrection += (int) $calledWithoutCorrection;
        }

        Assert::true($false <= 0.05 * $tests, sprintf('%d false decisions in %d tests', $false, $tests));
        // the same data, looked at every day with an ordinary 95% interval
        Assert::true($falseWithoutCorrection > 0.15 * $tests, sprintf('only %d of %d without the correction', $falseWithoutCorrection, $tests));
    }

    public static function conversionProvider(): iterable
    {
        yield 'two variants, 1%' => [[1, 1], 0.01, 500];
        yield 'two variants, 3%' => [[1, 1], 0.03, 200];
        yield 'nine to one, 2%' => [[9, 1], 0.02, 100];
        yield 'four variants, 3%' => [[1, 1, 1, 1], 0.03, 200];
    }

    /**
     * @param non-empty-list<int> $weights
     */
    #[DataProvider('revenueProvider')]
    public function rarelyCallsIdenticalRevenueDifferent(array $weights, float $buyers, float $sigma, int $daily): void
    {
        $tests = 200;
        $visitors = new SimulatedVisitors(seed: 20261229);
        $plan = $this->plan($weights, $daily);
        $false = 0;

        for ($test = 0; $test < $tests; ++$test) {
            $sums = array_fill_keys(array_keys($plan->weights), value: ['participants' => 0, 'net' => 0, 'squares' => 0.0, 'orders' => 0]);
            $called = false;

            for ($day = 0; $day < self::DAYS; ++$day) {
                foreach ($plan->weights as $variant => $weight) {
                    $orders = $visitors->converted($daily * $weight, $buyers);
                    $sums[$variant]['participants'] += $daily * $weight;
                    $sums[$variant]['orders'] += $orders;

                    for ($order = 0; $order < $orders; ++$order) {
                        $amount = $visitors->amount($sigma);
                        $sums[$variant]['net'] += $amount;
                        $sums[$variant]['squares'] += (float) $amount ** 2;
                    }
                }

                $report = (new TestAnalysis(plan: $plan, assigned: array_map(
                    static fn(array $sum): int => $sum['participants'],
                    $sums,
                )))->revenue(metric: 'metric', variants: array_map(static fn(string $name): RevenueData => new RevenueData(
                    variant: $name,
                    participants: $sums[$name]['participants'],
                    gross: $sums[$name]['net'],
                    refunds: 0,
                    net: $sums[$name]['net'],
                    netSquares: $sums[$name]['squares'],
                    orders: $sums[$name]['orders'],
                    orderSquares: $sums[$name]['orders'],
                    netOrderProducts: $sums[$name]['net'],
                ), array_keys($plan->weights)), problems: []);

                foreach ($report->comparisons as $comparison) {
                    $called = $called || $comparison->outcome !== Outcome::NoDecisionYet;
                }
            }

            $false += (int) $called;
        }

        Assert::true($false <= 0.05 * $tests, sprintf('%d false decisions in %d tests', $false, $tests));
    }

    public static function revenueProvider(): iterable
    {
        yield '95% zeros' => [[1, 1], 0.05, 1.0, 400];
        yield '98% zeros, heavy tail' => [[1, 1], 0.02, 1.5, 1_000];
        yield 'nine to one, heavy tail' => [[9, 1], 0.03, 1.5, 200];
    }

    public function findsTheEffectItWasPlannedFor(): void
    {
        $tests = 300;
        $visitors = new SimulatedVisitors(seed: 20261229);
        $plan = TestPlan::forConversion(
            control: 'control',
            weights: ['control' => 1, 'green' => 1],
            decidingMetrics: ['orders'],
            baselineRate: 0.03,
            minimalLift: 0.3,
        );
        $daily = (int) ceil($plan->plannedParticipants / 2 / self::DAYS);
        $found = 0;

        for ($test = 0; $test < $tests; ++$test) {
            $control = 0;
            $green = 0;

            for ($day = 1; $day <= self::DAYS; ++$day) {
                $control += $visitors->converted($daily, 0.03);
                $green += $visitors->converted($daily, 0.039);
                $participants = $day * $daily;
                $report = (new TestAnalysis(plan: $plan, assigned: ['control' => $participants, 'green' => $participants]))->conversion(metric: 'orders', variants: [
                    new ConversionData(variant: 'control', participants: $participants, converted: $control),
                    new ConversionData(variant: 'green', participants: $participants, converted: $green),
                ]);

                if ($report->betterThanControl() === ['green']) {
                    ++$found;

                    break;
                }
            }
        }

        Assert::true($found >= 0.8 * $tests, sprintf('%d of %d effects found', $found, $tests));
    }

    /**
     * @param non-empty-list<int> $weights
     */
    private function plan(array $weights, int $daily): TestPlan
    {
        return new TestPlan(
            control: 'v0',
            weights: array_combine(array_map(static fn(int $index): string => 'v' . $index, array_keys($weights)), $weights),
            plannedParticipants: self::DAYS * $daily * array_sum($weights),
            decidingMetrics: ['metric'],
        );
    }
}
