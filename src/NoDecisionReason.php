<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

/**
 * @api
 */
enum NoDecisionReason: string
{
    /** Too few events for the interval to be trusted. */
    case NotEnoughData = 'not_enough_data';

    /** The interval is valid and still contains zero. It is not a proof that the variants are equal. */
    case IntervalCoversZero = 'interval_covers_zero';

    /** The caller reported a problem that makes the amounts meaningless. */
    case DataProblem = 'data_problem';

    /** The metric is not listed in the plan as a deciding one. */
    case MetricDoesNotDecide = 'metric_does_not_decide';
}
