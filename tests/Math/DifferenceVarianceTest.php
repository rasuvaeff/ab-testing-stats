<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Math;

use Rasuvaeff\AbTesting\Stats\Math\DifferenceVariance;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(DifferenceVariance::class)]
final class DifferenceVarianceTest
{
    public function addsTheVariancesOfBothEstimates(): void
    {
        Assert::same(DifferenceVariance::of(variance: 8.0, size: 4.0, otherVariance: 2.0, otherSize: 4.0), 2.5);
    }

    public function keepsTheUsualTermWhenTheSmallVariantIsTheNoisyOne(): void
    {
        Assert::same(DifferenceVariance::of(variance: 2.0, size: 8.0, otherVariance: 8.0, otherSize: 2.0), 4.25);
    }

    public function doesNotTrustASmallVariantThatLooksCalm(): void
    {
        Assert::same(DifferenceVariance::of(variance: 8.0, size: 8.0, otherVariance: 0.0, otherSize: 2.0), 4.0);
        Assert::same(DifferenceVariance::of(variance: 0.0, size: 2.0, otherVariance: 8.0, otherSize: 8.0), 4.0);
    }
}
