<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

/**
 * What the data says about one variant against the control, and nothing about variants against each other.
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
