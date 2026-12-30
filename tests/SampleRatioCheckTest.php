<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests;

use Rasuvaeff\AbTesting\Stats\SampleRatioCheck;
use Rasuvaeff\AbTesting\Stats\TestPlan;
use Rasuvaeff\AbTesting\Stats\Tests\Support\Reference;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(SampleRatioCheck::class)]
final class SampleRatioCheckTest
{
    /**
     * @param list<int> $weights
     * @param list<int> $counts
     */
    #[DataProvider('referenceProvider')]
    public function agreesWithTheReference(array $weights, array $counts, float $pValue): void
    {
        $check = $this->check($weights, $counts);

        // relative: an alarm is a p-value far below one, and an absolute tolerance would accept any of them
        Reference::assertRelativelyClose(actual: $check->pValue, expected: $pValue, tolerance: 1e-6);
        Assert::same($check->passed, $pValue > 0.01);
    }

    public static function referenceProvider(): iterable
    {
        foreach (Reference::cases('sampleRatios') as $case) {
            yield implode('/', $case['weights']) . ': ' . implode('/', $case['counts']) => [$case['weights'], $case['counts'], $case['pValue']];
        }
    }

    /**
     * The harm the wide priors are there for: with one prior of 1000 participants this split passed,
     * and the test went on to call the variant better.
     *
     * @param list<int> $counts
     */
    #[DataProvider('smallTestProvider')]
    public function seesAGrossImbalanceInASmallTest(array $counts, bool $passed): void
    {
        Assert::same($this->check([1, 1], $counts)->passed, $passed);
    }

    public static function smallTestProvider(): iterable
    {
        yield 'the variant lost half' => [[200, 100], false];
        yield 'the control lost half' => [[100, 200], false];
        yield 'nobody lost' => [[150, 150], true];
        yield 'too few to tell' => [[20, 10], true];
    }

    public function neverReportsMoreThanCertainty(): void
    {
        Assert::same($this->check([1, 1], [5_000, 5_000])->pValue, 1.0);
    }

    /**
     * A thousand variants split exactly as planned: the odds are below the smallest float.
     */
    public function staysAtCertaintyWhenTheOddsVanish(): void
    {
        $check = $this->check(array_fill(0, 1_000, 1), array_fill(0, 1_000, 1_000_000_000));

        Assert::same($check->pValue, 1.0);
        Assert::true($check->passed);
    }

    public function staysFiniteForAHopelessSplit(): void
    {
        $check = $this->check([1, 1], [10_000_000, 1]);

        Assert::same($check->pValue, 0.0);
        Assert::false($check->passed);
    }

    /**
     * @param list<int> $weights
     * @param list<int> $counts
     */
    private function check(array $weights, array $counts): SampleRatioCheck
    {
        $plan = new TestPlan(control: '0', weights: $weights, plannedParticipants: 1_000, decidingMetrics: ['orders']);

        return SampleRatioCheck::of($plan, $counts);
    }
}
