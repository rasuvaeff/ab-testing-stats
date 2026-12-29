<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Math;

use Rasuvaeff\AbTesting\Stats\Interval;
use Rasuvaeff\AbTesting\Stats\Math\Moments;
use Rasuvaeff\AbTesting\Stats\Math\PairInterval;
use Rasuvaeff\AbTesting\Stats\TestPlan;
use Rasuvaeff\AbTesting\Stats\Tests\Support\Reference;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(PairInterval::class)]
#[Covers(Interval::class)]
final class PairIntervalTest
{
    private const float TOLERANCE = 1e-10;

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('conversionProvider')]
    public function agreesWithTheReferenceForConversions(array $case): void
    {
        $interval = PairInterval::between(
            plan: $this->plan($case),
            variant: 'variant',
            control: Moments::rate(...$case['control']),
            moments: Moments::rate(...$case['variant']),
        );

        $this->assertInterval($interval, $case, $case['estimate']);
    }

    public static function conversionProvider(): iterable
    {
        foreach (Reference::cases('conversions') as $case) {
            yield $case['name'] => [$case];
        }
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('revenueProvider')]
    public function agreesWithTheReferenceForRevenueAndOrderValue(array $case): void
    {
        $means = array_map(
            static fn(array $sums): Moments => Moments::mean($sums['participants'], $sums['net'], $sums['netSquares']),
            [$case['control'], $case['variant']],
        );
        $ratios = array_map(
            static fn(array $sums): Moments => Moments::ratio(
                $sums['participants'],
                $sums['net'],
                $sums['netSquares'],
                $sums['orders'],
                $sums['orderSquares'],
                $sums['products'],
            ),
            [$case['control'], $case['variant']],
        );

        $mean = PairInterval::between(plan: $this->plan($case), variant: 'variant', control: $means[0], moments: $means[1]);
        $ratio = PairInterval::between(plan: $this->plan($case), variant: 'variant', control: $ratios[0], moments: $ratios[1]);

        $this->assertInterval($mean, $case['mean'], $means[0]->value());
        $this->assertInterval($ratio, $case['averageOrderValue'], $ratios[0]->value());
    }

    public static function revenueProvider(): iterable
    {
        foreach (Reference::cases('revenues') as $case) {
            yield $case['name'] => [$case];
        }
    }

    /**
     * Half of a plan whose third variant takes the rest, so that the pair is only a part of the test.
     *
     * @param array<string, mixed> $case
     */
    private function plan(array $case): TestPlan
    {
        return new TestPlan(
            control: 'control',
            weights: ['control' => 2, 'variant' => 1, 'other' => 3],
            plannedParticipants: (int) (2 * $case['pairPlanned']),
            decidingMetrics: ['metric'],
            errorLevel: 2.0 * $case['errorLevel'],
        );
    }

    /**
     * @param array<string, float> $expected
     */
    private function assertInterval(Interval $actual, array $expected, float $scale): void
    {
        $tolerance = self::TOLERANCE * abs($scale) / max(1.0, abs($expected['estimate']));

        Reference::assertClose(actual: $actual->estimate, expected: $expected['estimate'], tolerance: $tolerance);
        Reference::assertClose(actual: $actual->lower, expected: $expected['lower'], tolerance: $tolerance);
        Reference::assertClose(actual: $actual->upper, expected: $expected['upper'], tolerance: $tolerance);
    }
}
