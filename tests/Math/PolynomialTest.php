<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Math;

use Rasuvaeff\AbTesting\Stats\Math\Polynomial;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(Polynomial::class)]
final class PolynomialTest
{
    public function takesTheHighestPowerFirst(): void
    {
        Assert::same(Polynomial::at(coefficients: [2.0, 0.0, -1.0], x: 3.0), 17.0);
        Assert::same(Polynomial::at(coefficients: [5.0], x: 100.0), 5.0);
        Assert::same(Polynomial::at(coefficients: [], x: 1.0), 0.0);
    }
}
