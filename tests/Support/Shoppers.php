<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Support;

use Rasuvaeff\AbTesting\Stats\RevenueData;

/**
 * Adds up rows the way a query would.
 */
final readonly class Shoppers
{
    /**
     * @param list<array{int, int}> $shoppers net amount and orders of every participant
     */
    public static function sums(string $variant, array $shoppers, int $scale = 1): RevenueData
    {
        $net = 0;
        $netSquares = 0.0;
        $orders = 0;
        $orderSquares = 0.0;
        $products = 0.0;

        foreach ($shoppers as [$amount, $count]) {
            $amount *= $scale;
            $net += $amount;
            $netSquares += (float) $amount ** 2;
            $orders += $count;
            $orderSquares += (float) $count ** 2;
            $products += (float) $amount * $count;
        }

        return new RevenueData(
            variant: $variant,
            participants: \count($shoppers),
            gross: $net,
            refunds: 0,
            net: $net,
            netSquares: $netSquares,
            orders: $orders,
            orderSquares: $orderSquares,
            netOrderProducts: $products,
        );
    }
}
