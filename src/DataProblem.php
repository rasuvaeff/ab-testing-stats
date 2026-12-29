<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

/**
 * Problems only the source of the numbers can see. Any of them leaves the revenue without a verdict.
 *
 * @api
 */
enum DataProblem: string
{
    case MixedCurrencies = 'mixed_currencies';
    case MissingAmounts = 'missing_amounts';
    case RefundsAboveOrders = 'refunds_above_orders';
}
