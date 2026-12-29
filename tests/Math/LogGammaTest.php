<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Math;

use Rasuvaeff\AbTesting\Stats\Math\LogGamma;
use Rasuvaeff\AbTesting\Stats\Tests\Support\Reference;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(LogGamma::class)]
final class LogGammaTest
{
    #[DataProvider('referenceProvider')]
    public function agreesWithSciPy(float $x, float $value): void
    {
        Reference::assertClose(actual: LogGamma::of($x), expected: $value, tolerance: 1e-14);
    }

    public static function referenceProvider(): iterable
    {
        foreach (Reference::cases('logGammas') as $case) {
            yield sprintf('x = %.17g', $case['x']) => [(float) $case['x'], (float) $case['value']];
        }
    }

    #[Property(runs: 300)]
    public function followsTheRecurrence(float $x): void
    {
        Reference::assertClose(actual: LogGamma::of($x + 1.0) - LogGamma::of($x), expected: log($x), tolerance: 1e-11);
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function followsTheRecurrenceGenerators(): array
    {
        return ['x' => Gen::floatBetween(0.001, 2_000.0)];
    }
}
