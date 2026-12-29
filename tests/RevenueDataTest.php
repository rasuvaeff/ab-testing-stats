<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests;

use Rasuvaeff\AbTesting\Stats\RevenueData;
use Rasuvaeff\AbTesting\Stats\Tests\Support\ShopperGenerators;
use Rasuvaeff\AbTesting\Stats\Tests\Support\Shoppers;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(RevenueData::class)]
final class RevenueDataTest
{
    public function keepsWhatItWasGiven(): void
    {
        $data = $this->data();

        Assert::same(
            [$data->variant, $data->participants, $data->gross, $data->refunds, $data->net, $data->netSquares, $data->orders, $data->orderSquares, $data->netOrderProducts],
            ['green', 4, 100, 20, 80, 3_000.0, 4, 6.0, 130.0],
        );
    }

    public function acceptsACapThatCutsTheNetRevenue(): void
    {
        Assert::same($this->data(net: 60, netSquares: 1_400.0, netOrderProducts: 90.0)->net, 60);
    }

    public function acceptsAVariantNobodySaw(): void
    {
        $data = $this->data(participants: 0, gross: 0, refunds: 0, net: 0, netSquares: 0.0, orders: 0, orderSquares: 0.0, netOrderProducts: 0.0);

        Assert::same($data->participants, 0);
    }

    public function acceptsSumsAtTheLimitOfWhatIsPossible(): void
    {
        // three people who each paid 10 in one order: every check holds with equality, squares rounded down by a hair
        $data = $this->data(
            participants: 3,
            gross: 30,
            refunds: 0,
            net: 30,
            netSquares: 300.0 * (1.0 - 1e-12),
            orders: 3,
            orderSquares: 3.0 * (1.0 - 1e-12),
            netOrderProducts: 30.0,
        );

        Assert::same($data->net, 30);
    }

    /**
     * @param list<array{int, int}> $shoppers
     */
    #[Property(runs: 200, generators: [ShopperGenerators::class, 'one'])]
    public function acceptsTheSumsOfAnyRows(array $shoppers): void
    {
        $data = Shoppers::sums(variant: 'green', shoppers: $shoppers);

        Assert::same($data->participants, \count($shoppers));
    }

    /**
     * @param array<string, int|float> $arguments
     */
    #[DataProvider('invalidProvider')]
    public function rejectsImpossibleSums(array $arguments, string $message): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage($message);

        $this->data(...$arguments);
    }

    public static function invalidProvider(): iterable
    {
        $negative = 'Counts and amounts of variant "green" must not be negative';
        $net = 'Sum of squares of net revenue of variant "green" is impossible for its sum and participants';
        $orders = 'Sum of squares of orders of variant "green" is impossible for its sum and participants';
        $products = 'Sum of products of variant "green" is impossible for its sums of squares';

        yield 'negative participants' => [['participants' => -1], $negative];
        yield 'negative gross' => [['gross' => -1, 'refunds' => 0, 'net' => -1], $negative];
        yield 'negative refunds' => [['refunds' => -1], $negative];
        yield 'negative orders' => [['orders' => -1], $negative];
        yield 'net above gross minus refunds' => [['net' => 81], 'Net revenue of variant "green" must not exceed gross revenue minus refunds'];
        yield 'squares in major units' => [['netSquares' => 0.3], $net];
        yield 'squares just below the limit' => [['netSquares' => 1_599.9], $net];
        yield 'infinite squares' => [['netSquares' => \INF], $net];
        yield 'squares are not a number' => [['netSquares' => \NAN], $net];
        yield 'order squares below the limit' => [['orderSquares' => 3.9], $orders];
        yield 'products above the limit' => [['netOrderProducts' => 134.2], $products];
        yield 'products below the limit' => [['netOrderProducts' => -134.2], $products];
        yield 'products are not a number' => [['netOrderProducts' => \NAN], $products];
        yield 'money without participants' => [['participants' => 0], $net];
    }

    /**
     * Net 10, 20, 0 and 50 in 1, 1, 0 and 2 orders.
     */
    private function data(
        int $participants = 4,
        int $gross = 100,
        int $refunds = 20,
        int $net = 80,
        float $netSquares = 3_000.0,
        int $orders = 4,
        float $orderSquares = 6.0,
        float $netOrderProducts = 130.0,
    ): RevenueData {
        return new RevenueData(
            variant: 'green',
            participants: $participants,
            gross: $gross,
            refunds: $refunds,
            net: $net,
            netSquares: $netSquares,
            orders: $orders,
            orderSquares: $orderSquares,
            netOrderProducts: $netOrderProducts,
        );
    }
}
