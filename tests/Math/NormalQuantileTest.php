<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Math;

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
#[Covers(NormalQuantile::class)]
final class NormalQuantileTest
{
    #[DataProvider('referenceProvider')]
    public function agreesWithSciPy(float $probability, float $quantile): void
    {
        Reference::assertClose(actual: NormalQuantile::at($probability), expected: $quantile, tolerance: 2e-15);
    }

    public static function referenceProvider(): iterable
    {
        foreach (Reference::cases('quantiles') as $case) {
            yield sprintf('p = %.17g', $case['p']) => [$case['p'], $case['z']];
        }
    }

    #[Property(runs: 300)]
    public function isAntisymmetricAndIncreasing(float $probability, float $step): void
    {
        Reference::assertClose(actual: NormalQuantile::at(1.0 - $probability), expected: -NormalQuantile::at($probability), tolerance: 1e-11);
        Assert::true(NormalQuantile::at($probability + $step) > NormalQuantile::at($probability));
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function isAntisymmetricAndIncreasingGenerators(): array
    {
        return [
            'probability' => Gen::floatBetween(1e-4, 0.9),
            'step' => Gen::floatBetween(1e-6, 0.0999),
        ];
    }

    /**
     * The approximation switches formula at these points.
     */
    public static function isAntisymmetricAndIncreasingExamples(): iterable
    {
        yield 'lower switch' => [0.075 - 1e-9, 2e-9];
        yield 'upper switch' => [0.925 - 1e-9, 2e-9];
    }
}
