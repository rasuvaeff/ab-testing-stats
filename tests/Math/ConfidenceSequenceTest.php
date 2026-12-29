<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Math;

use Rasuvaeff\AbTesting\Stats\Math\ConfidenceSequence;
use Rasuvaeff\AbTesting\Stats\Math\NormalQuantile;
use Rasuvaeff\AbTesting\Stats\Tests\Support\Reference;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(ConfidenceSequence::class)]
final class ConfidenceSequenceTest
{
    #[DataProvider('referenceProvider')]
    public function agreesWithThePaper(float $errorLevel, int $planned, int $participants, float $critical): void
    {
        $sequence = new ConfidenceSequence(errorLevel: $errorLevel, plannedParticipants: $planned);

        Reference::assertRelativelyClose(actual: $sequence->criticalValue($participants), expected: $critical, tolerance: 1e-12);
    }

    public static function referenceProvider(): iterable
    {
        foreach (Reference::cases('boundaries') as $case) {
            yield sprintf('level %.4g, %d of %d', $case['errorLevel'], $case['participants'], $case['planned'])
                => [$case['errorLevel'], $case['planned'], $case['participants'], $case['critical']];
        }
    }

    #[Property(runs: 300)]
    public function isTheNarrowestAtThePlannedSize(float $errorLevel, int $planned, float $share): void
    {
        $sequence = new ConfidenceSequence(errorLevel: $errorLevel, plannedParticipants: $planned);
        $atPlan = ConfidenceSequence::criticalValueAtPlan($errorLevel);

        Reference::assertRelativelyClose(actual: $sequence->criticalValue($planned), expected: $atPlan, tolerance: 1e-12);
        Assert::true($sequence->criticalValue($planned * $share) >= $atPlan * (1.0 - 1e-12));
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function isTheNarrowestAtThePlannedSizeGenerators(): array
    {
        return [
            'errorLevel' => Gen::floatBetween(1e-6, 0.49),
            'planned' => Gen::intBetween(10, 10_000_000),
            'share' => Gen::floatBetween(0.001, 50.0),
        ];
    }

    #[Property(runs: 200)]
    public function isWiderThanAnIntervalForOneLook(float $errorLevel): void
    {
        Assert::true(ConfidenceSequence::criticalValueAtPlan($errorLevel) > NormalQuantile::at(1.0 - $errorLevel / 2.0));
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function isWiderThanAnIntervalForOneLookGenerators(): array
    {
        return ['errorLevel' => Gen::floatBetween(1e-6, 0.49)];
    }
}
