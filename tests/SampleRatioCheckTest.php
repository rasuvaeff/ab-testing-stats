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

        Reference::assertClose(actual: $check->pValue, expected: $pValue, tolerance: 1e-8);
        Assert::same($check->passed, $pValue > 0.01);
    }

    public static function referenceProvider(): iterable
    {
        foreach (Reference::cases('sampleRatios') as $case) {
            yield implode('/', $case['weights']) . ': ' . implode('/', $case['counts']) => [$case['weights'], $case['counts'], $case['pValue']];
        }
    }

    public function neverReportsMoreThanCertainty(): void
    {
        Assert::same($this->check([1, 1], [5_000, 5_000])->pValue, 1.0);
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
