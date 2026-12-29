<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Math;

use Rasuvaeff\AbTesting\Stats\Math\Moments;
use Rasuvaeff\AbTesting\Stats\Tests\Support\Reference;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(Moments::class)]
final class MomentsTest
{
    public function countsAMeanFromItsSums(): void
    {
        // 1, 2, 3, 4, 5
        $moments = Moments::mean(participants: 5, sum: 15.0, squares: 55.0);

        Assert::same($moments->participants, 5);
        Assert::same($moments->value(), 3.0);
        Assert::same($moments->variance(), 2.5);
    }

    public function countsARateFromParticipantsAndConverted(): void
    {
        $moments = Moments::rate(participants: 5, converted: 2);

        Assert::same($moments->value(), 0.4);
        Reference::assertClose(actual: $moments->variance(), expected: 0.3, tolerance: 1e-15);
    }

    public function countsARatioByTheDeltaMethod(): void
    {
        // net 10, 20, 0, 50; orders 1, 1, 0, 2: ratio 20, residuals -10, 0, 0, 10, orders per participant 1
        $moments = Moments::ratio(
            participants: 4,
            sum: 80.0,
            squares: 3_000.0,
            denominator: 4.0,
            denominatorSquares: 6.0,
            products: 130.0,
        );

        Assert::same($moments->value(), 20.0);
        Reference::assertClose(actual: $moments->variance(), expected: 200.0 / 3.0, tolerance: 1e-14);
        Reference::assertClose(actual: $moments->denominatorEvents(), expected: 16.0 / 6.0, tolerance: 1e-15);
    }

    public function scalesTheRatioVarianceByTheMeanDenominator(): void
    {
        // the same people among eight, half of whom bought nothing
        $moments = Moments::ratio(
            participants: 8,
            sum: 80.0,
            squares: 3_000.0,
            denominator: 4.0,
            denominatorSquares: 6.0,
            products: 130.0,
        );

        Reference::assertClose(actual: $moments->variance(), expected: 200.0 / 7.0 * 4.0, tolerance: 1e-14);
    }

    public function hasNoValueWithoutADenominator(): void
    {
        Assert::null(Moments::rate(participants: 0, converted: 0)->value());
        Assert::null(Moments::ratio(
            participants: 9,
            sum: 0.0,
            squares: 0.0,
            denominator: 0.0,
            denominatorSquares: 0.0,
            products: 0.0,
        )->value());
    }

    public function roundingNeverMakesAVarianceNegative(): void
    {
        // ten participants who all brought 0.1: the exact residual is zero, the floating point one is below
        $moments = Moments::mean(participants: 10, sum: 1.0, squares: 0.1 - 1e-17);

        Assert::same($moments->variance(), 0.0);
    }

    public function expectsTheEventsOfTheSmallerVariantFromBothTogether(): void
    {
        $large = Moments::rate(participants: 9_000, converted: 180);
        $small = Moments::rate(participants: 1_000, converted: 0);

        Assert::same($large->sharedEvents($small), 18.0);
        Assert::same($small->sharedEvents($large), 18.0);
    }

    public function countsThoseWhoDidNotConvertAsEventsToo(): void
    {
        $control = Moments::rate(participants: 1_000, converted: 990);
        $variant = Moments::rate(participants: 1_000, converted: 994);

        Assert::same($control->sharedEvents($variant), 8.0);
    }

    public function countsOneLargeOrderAsLittleMoreThanOneEvent(): void
    {
        // 99 buyers paid 1 and one paid 1000
        $variant = Moments::mean(participants: 5_000, sum: 1_099.0, squares: 1_000_099.0);
        $control = Moments::mean(participants: 5_000, sum: 100.0, squares: 100.0);

        Reference::assertClose(actual: $control->sharedEvents($variant), expected: 1_199.0 ** 2 / 1_000_199.0 / 2.0, tolerance: 1e-15);
    }

    public function hasNoEventsWithoutParticipantsOrMoney(): void
    {
        $empty = Moments::mean(participants: 0, sum: 0.0, squares: 0.0);
        $broke = Moments::mean(participants: 10, sum: 0.0, squares: 0.0);

        Assert::same($empty->sharedEvents($empty), 0.0);
        Assert::same($broke->sharedEvents($broke), 0.0);
        Assert::same($broke->sharedEvents($empty), 0.0);
    }

    public function countsTheOtherOutcomeOnlyWhenBothHaveIt(): void
    {
        $rate = Moments::rate(participants: 100, converted: 80);
        $mean = Moments::mean(participants: 100, sum: 80.0, squares: 80.0);

        Assert::same($rate->sharedEvents($rate), 20.0);
        Assert::same($rate->sharedEvents($mean), 80.0);
        Assert::same($mean->sharedEvents($rate), 80.0);
    }

    /**
     * @param non-empty-list<array{int, int}> $shoppers net amount and orders of one participant
     */
    #[Property(runs: 200)]
    public function agreesWithTheVarianceOfTheRows(array $shoppers): void
    {
        $net = array_column($shoppers, column_key: 0);
        $orders = array_column($shoppers, column_key: 1);
        $size = \count($shoppers);
        $moments = Moments::ratio(
            participants: $size,
            sum: array_sum($net),
            squares: self::products($net, $net),
            denominator: array_sum($orders),
            denominatorSquares: self::products($orders, $orders),
            products: self::products($net, $orders),
        );

        $ratio = array_sum($net) / array_sum($orders);
        $influence = array_map(
            static fn(array $shopper): float => ($shopper[0] - $ratio * $shopper[1]) / (array_sum($orders) / $size),
            $shoppers,
        );

        Reference::assertClose(
            actual: $moments->variance(),
            expected: self::products($influence, $influence) / ($size - 1),
            tolerance: 1e-9,
        );
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function agreesWithTheVarianceOfTheRowsGenerators(): array
    {
        return [
            'shoppers' => Gen::arrayOf(Gen::tuple(Gen::intBetween(0, 5_000), Gen::intBetween(1, 5)), minSize: 2, maxSize: 40),
        ];
    }

    /**
     * @param list<int|float> $left
     * @param list<int|float> $right
     */
    private static function products(array $left, array $right): float
    {
        return (float) array_sum(array_map(static fn(int|float $a, int|float $b): int|float => $a * $b, $left, $right));
    }
}
