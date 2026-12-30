<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

/**
 * One variant against the control. What cannot be vouched for is null, not a number with a warning.
 *
 * @api
 */
final readonly class Comparison
{
    /**
     * @param ?NoDecisionReason $reason set together with Outcome::NoDecisionYet only
     * @param ?float $controlValue observed value of the metric, null without participants
     * @param ?float $variantValue observed value of the metric, null without participants
     * @param ?Interval $difference variant minus control, null with a sample ratio mismatch, a data problem or too little data
     * @param ?float $lift the same difference relative to the control, a point value for display; null when the interval is,
     *                     and when the control value is zero or below: there is nothing to relate to
     * @param float $effectiveEvents events the verdict rests on, TestAnalysis::MINIMUM_EVENTS are needed
     */
    public function __construct(
        public string $variant,
        public Outcome $outcome,
        public ?NoDecisionReason $reason,
        public ?float $controlValue,
        public ?float $variantValue,
        public ?Interval $difference,
        public ?float $lift,
        public float $effectiveEvents,
    ) {}
}
