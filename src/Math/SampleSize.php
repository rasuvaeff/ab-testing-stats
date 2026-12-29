<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Math;

/**
 * Participants a test needs so that its last planned look alone finds the effect with the given power.
 * The earlier looks only add to it.
 *
 * @internal
 */
final readonly class SampleSize
{
    /**
     * The analysis starts at 30 effective events. Planned at exactly 30, half of the tests would end below.
     */
    private const float PLANNED_EVENTS = 45.0;

    public function __construct(
        private float $errorLevel,
        private float $power,
    ) {}

    /**
     * @param float $controlShare share of all participants that goes to the control
     * @param float $variantShare share of all participants that goes to the variant
     * @param float $eventsPerParticipant effective events one participant is expected to bring
     *
     * @return float participants of the whole test, all variants together
     */
    public function total(
        float $controlShare,
        float $variantShare,
        float $controlVariance,
        float $variantVariance,
        float $difference,
        float $eventsPerParticipant,
    ): float {
        $distance = ConfidenceSequence::criticalValueAtPlan($this->errorLevel) + NormalQuantile::at($this->power);
        $variance = DifferenceVariance::of($controlVariance, $controlShare, $variantVariance, $variantShare);

        return max(
            $distance * $distance * $variance / ($difference * $difference),
            self::PLANNED_EVENTS / ($eventsPerParticipant * min($controlShare, $variantShare)),
        );
    }
}
