<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

/**
 * Explains where the net revenue of one variant comes from. Nothing here names a winner.
 *
 * @api
 */
final readonly class RevenueSummary
{
    /**
     * @param ?float $refundRate refunds divided by gross, null without gross revenue
     * @param ?float $averageOrderValue net revenue per order that was not refunded in full
     * @param ?Interval $averageOrderValueDifference variant minus control, null for the control and wherever it cannot be vouched for
     */
    public function __construct(
        public int $gross,
        public int $refunds,
        public int $net,
        public int $orders,
        public ?float $refundRate,
        public ?float $averageOrderValue,
        public ?Interval $averageOrderValueDifference,
    ) {}
}
