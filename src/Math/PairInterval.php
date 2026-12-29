<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Math;

use Rasuvaeff\AbTesting\Stats\Interval;
use Rasuvaeff\AbTesting\Stats\TestPlan;

/**
 * Interval for the difference between a variant and the control that holds at every look at once.
 *
 * @internal
 */
final readonly class PairInterval
{
    /**
     * Both variants need a value and at least two participants.
     */
    public static function between(TestPlan $plan, string $variant, Moments $control, Moments $moments): Interval
    {
        $sequence = new ConfidenceSequence(
            errorLevel: $plan->comparisonErrorLevel(),
            plannedParticipants: (float) $plan->plannedParticipants * ($plan->share($plan->control) + $plan->share($variant)),
        );
        $variance = DifferenceVariance::of(
            $control->variance(),
            $control->participants,
            $moments->variance(),
            $moments->participants,
        );
        $estimate = (float) $moments->value() - (float) $control->value();
        $halfWidth = $sequence->criticalValue($control->participants + $moments->participants) * sqrt($variance);

        return new Interval(estimate: $estimate, lower: $estimate - $halfWidth, upper: $estimate + $halfWidth);
    }
}
