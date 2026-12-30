<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

/**
 * What only the source of the numbers can know about the amounts. Any of them leaves the revenue without a
 * verdict and without an interval; Report::$problems names them.
 *
 * @api
 */
enum DataProblem: string
{
    case MixedCurrencies = 'mixed_currencies';
    case MissingAmounts = 'missing_amounts';
    case RefundsAboveOrders = 'refunds_above_orders';

    /**
     * The sum is preliminary: refunds are not taken off yet, or not all of them could have come. Not a mistake
     * in the data, but a variant that sells more and gets more of it back looks better than it is.
     */
    case PreliminaryAmounts = 'preliminary_amounts';
}
