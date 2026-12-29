<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Math;

/**
 * Gaussian mixture confidence sequence: how many standard errors wide an interval has to be so that it
 * holds at every look at once.
 *
 * Waudby-Smith, Arbour, Sinha, Kennedy, Ramdas, "Time-uniform central limit theory and asymptotic
 * confidence sequences", arXiv:2103.06476v9: the boundary is eq. (8), the tuning is eq. (49).
 *
 * @internal
 */
final readonly class ConfidenceSequence
{
    /**
     * rho squared times the planned size, eq. (49).
     */
    private float $tuning;

    public function __construct(
        private float $errorLevel,
        private float $plannedParticipants,
    ) {
        $this->tuning = self::squaredCriticalValueAtPlan($errorLevel) - 1.0;
    }

    /**
     * The interval is the narrowest at the planned size, where the boundary has a closed form.
     */
    public static function criticalValueAtPlan(float $errorLevel): float
    {
        return sqrt(self::squaredCriticalValueAtPlan($errorLevel));
    }

    public function criticalValue(float $participants): float
    {
        $time = $this->tuning * $participants / $this->plannedParticipants;

        return sqrt(2.0 * ($time + 1.0) / $time * log(sqrt($time + 1.0) / $this->errorLevel));
    }

    /**
     * -W(-errorLevel^2 / e) on the lower branch of the Lambert function, that is the root above one of
     * y - ln(y) = 1 - 2 ln(errorLevel). The iteration contracts by 1/y at every step.
     */
    private static function squaredCriticalValueAtPlan(float $errorLevel): float
    {
        $target = 1.0 - 2.0 * log($errorLevel);
        $root = $target;

        do {
            $previous = $root;
            $root = $target + log($previous);
        } while (abs($root - $previous) > 1e-14 * $root);

        return $root;
    }
}
