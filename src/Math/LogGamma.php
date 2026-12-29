<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Math;

/**
 * Natural logarithm of the gamma function for a positive argument: Stirling's series from 10 upwards,
 * the recurrence below.
 *
 * @internal
 */
final readonly class LogGamma
{
    private const float SERIES_FROM = 10.0;

    /**
     * Bernoulli coefficients of 1/x, 1/x^3, 1/x^5 ..., highest power first.
     */
    private const array SERIES = [-691.0 / 360_360.0, 1.0 / 1_188.0, -1.0 / 1_680.0, 1.0 / 1_260.0, -1.0 / 360.0, 1.0 / 12.0];

    public static function of(float $x): float
    {
        $shift = 0.0;

        while ($x < self::SERIES_FROM) {
            $shift += log($x);
            $x += 1.0;
        }

        $series = Polynomial::at(coefficients: self::SERIES, x: 1.0 / ($x * $x));

        return ($x - 0.5) * log($x) - $x + 0.5 * log(2.0 * M_PI) + $series / $x - $shift;
    }
}
