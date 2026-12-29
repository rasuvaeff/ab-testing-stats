<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Math;

/**
 * @internal
 */
final readonly class Polynomial
{
    /**
     * @param list<float> $coefficients highest power first
     */
    public static function at(array $coefficients, float $x): float
    {
        $value = 0.0;

        foreach ($coefficients as $coefficient) {
            $value = $value * $x + $coefficient;
        }

        return $value;
    }
}
