<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

/**
 * What the data says about one variant against the control, and nothing about variants against each other.
 * Better is a higher value, or a lower one for a metric in TestPlan::$lowerIsBetter.
 *
 * @api
 */
enum Outcome: string
{
    case BetterThanControl = 'better_than_control';
    case WorseThanControl = 'worse_than_control';
    case NoDecisionYet = 'no_decision_yet';
    case SampleRatioMismatch = 'sample_ratio_mismatch';
}
