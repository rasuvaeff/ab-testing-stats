<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Math;

/**
 * Variance of the difference between two independent estimates.
 *
 * The first term is the usual one for unequal variances. The second one swaps the sizes, which equals
 * using one common variance for both variants. A small variant that has not met a large order yet
 * underestimates its own variance, and at 90/10 the usual term alone exceeds the declared level
 * (docs/method.md). The larger of the two can only widen the interval. Not from the paper.
 *
 * @internal
 */
final readonly class DifferenceVariance
{
    public static function of(float $variance, float $size, float $otherVariance, float $otherSize): float
    {
        return max(
            $variance / $size + $otherVariance / $otherSize,
            $variance / $otherSize + $otherVariance / $size,
        );
    }
}
