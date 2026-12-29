<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

/**
 * One variant of the net revenue metric. Amounts are in minor units of one currency.
 *
 * Every square and product is taken per participant and then added up: a participant with two orders
 * contributes the square of the total, not the sum of two squares.
 *
 * @api
 */
final readonly class RevenueData
{
    /**
     * Sums come from floating point aggregates, so the checks below leave room for rounding.
     */
    private const float ROUNDING = 1.0 + 1e-9;

    /**
     * @param int $participants participants whose attribution and refund windows have closed, buyers or not
     * @param int $gross everything ordered
     * @param int $refunds everything refunded in time
     * @param int $net gross minus refunds, every participant cut at the cap of the test. Without a cap the error level
     *                 may be exceeded when one variant has rarer and larger orders (docs/method.md)
     * @param float $netSquares sum of squares of the net amount per participant, cut the same way
     * @param int $orders orders that were not refunded in full
     * @param float $orderSquares sum of squares of the number of such orders per participant
     * @param float $netOrderProducts sum of the net amount times the number of such orders per participant
     */
    public function __construct(
        public string $variant,
        public int $participants,
        public int $gross,
        public int $refunds,
        public int $net,
        public float $netSquares,
        public int $orders,
        public float $orderSquares,
        public float $netOrderProducts,
    ) {
        if ($participants < 0 || $gross < 0 || $refunds < 0 || $orders < 0) {
            throw new \InvalidArgumentException(sprintf('Counts and amounts of variant "%s" must not be negative', $variant));
        }

        if ($net > $gross - $refunds) {
            throw new \InvalidArgumentException(sprintf(
                'Net revenue of variant "%s" must not exceed gross revenue minus refunds',
                $variant,
            ));
        }

        self::assertSquares(name: 'net revenue', variant: $variant, participants: $participants, sum: $net, squares: $netSquares);
        self::assertSquares(name: 'orders', variant: $variant, participants: $participants, sum: $orders, squares: $orderSquares);

        if (!(abs($netOrderProducts) <= sqrt($netSquares) * sqrt($orderSquares) * self::ROUNDING)) {
            throw new \InvalidArgumentException(sprintf(
                'Sum of products of variant "%s" is impossible for its sums of squares',
                $variant,
            ));
        }
    }

    /**
     * No sample has a sum of squares below the square of its sum divided by its size.
     */
    private static function assertSquares(string $name, string $variant, int $participants, int $sum, float $squares): void
    {
        if (!is_finite($squares) || $squares * (float) $participants * self::ROUNDING < (float) $sum * (float) $sum) {
            throw new \InvalidArgumentException(sprintf(
                'Sum of squares of %s of variant "%s" is impossible for its sum and participants',
                $name,
                $variant,
            ));
        }
    }
}
