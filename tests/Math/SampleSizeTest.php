<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Math;

use Rasuvaeff\AbTesting\Stats\Math\SampleSize;
use Rasuvaeff\AbTesting\Stats\Tests\Support\Reference;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

/**
 * Agreement with the reference is checked through the plan, see TestPlanTest.
 */
#[Test]
#[Covers(SampleSize::class)]
final class SampleSizeTest
{
    public function growsWithTheSquareOfTheEffect(): void
    {
        $size = new SampleSize(errorLevel: 0.05, power: 0.8);
        $total = static fn(float $difference): float => $size->total(
            controlShare: 0.5,
            variantShare: 0.5,
            controlVariance: 1.0,
            variantVariance: 1.0,
            difference: $difference,
            eventsPerParticipant: 1.0,
        );

        Reference::assertRelativelyClose(actual: $total(0.01), expected: 4.0 * $total(0.02), tolerance: 1e-12);
    }

    public function neverPlansBelowTheEventsTheAnalysisNeeds(): void
    {
        $size = new SampleSize(errorLevel: 0.05, power: 0.8);

        Assert::same($size->total(
            controlShare: 0.75,
            variantShare: 0.25,
            controlVariance: 0.0001,
            variantVariance: 0.0001,
            difference: 1.0,
            eventsPerParticipant: 0.5,
        ), 360.0);
    }
}
