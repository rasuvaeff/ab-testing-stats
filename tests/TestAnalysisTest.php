<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests;

use Rasuvaeff\AbTesting\Stats\Comparison;
use Rasuvaeff\AbTesting\Stats\ConversionData;
use Rasuvaeff\AbTesting\Stats\DataProblem;
use Rasuvaeff\AbTesting\Stats\Interval;
use Rasuvaeff\AbTesting\Stats\NoDecisionReason;
use Rasuvaeff\AbTesting\Stats\Outcome;
use Rasuvaeff\AbTesting\Stats\Report;
use Rasuvaeff\AbTesting\Stats\RevenueData;
use Rasuvaeff\AbTesting\Stats\RevenueSummary;
use Rasuvaeff\AbTesting\Stats\TestAnalysis;
use Rasuvaeff\AbTesting\Stats\TestPlan;
use Rasuvaeff\AbTesting\Stats\Tests\Support\Reference;
use Rasuvaeff\AbTesting\Stats\Tests\Support\ShopperGenerators;
use Rasuvaeff\AbTesting\Stats\Tests\Support\Shoppers;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Classify;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(TestAnalysis::class)]
#[Covers(RevenueSummary::class)]
final class TestAnalysisTest
{
    #[DataProvider('outcomeProvider')]
    public function separatesTheOutcomes(int $control, int $variant, Outcome $outcome, ?NoDecisionReason $reason): void
    {
        $comparison = $this->conversion([10_000, $control], [10_000, $variant])->comparisons['green'];

        Assert::same($comparison->variant, 'green');
        Assert::same($comparison->outcome, $outcome);
        Assert::same($comparison->reason, $reason);
    }

    public static function outcomeProvider(): iterable
    {
        yield 'better' => [200, 290, Outcome::BetterThanControl, null];
        yield 'worse' => [290, 200, Outcome::WorseThanControl, null];
        yield 'a broken variant' => [200, 0, Outcome::WorseThanControl, null];
        yield 'ahead but not enough' => [200, 240, Outcome::NoDecisionYet, NoDecisionReason::IntervalCoversZero];
        yield 'behind but not enough' => [240, 200, Outcome::NoDecisionYet, NoDecisionReason::IntervalCoversZero];
        yield 'equal' => [200, 200, Outcome::NoDecisionYet, NoDecisionReason::IntervalCoversZero];
        yield 'too few conversions' => [0, 59, Outcome::NoDecisionYet, NoDecisionReason::NotEnoughData];
        yield 'just enough conversions' => [0, 60, Outcome::BetterThanControl, null];
        yield 'too few who did not convert' => [9_941, 10_000, Outcome::NoDecisionYet, NoDecisionReason::NotEnoughData];
    }

    /**
     * Only the word changes: the numbers stay variant minus control.
     */
    #[DataProvider('outcomeProvider')]
    public function turnsTheOutcomeOverWhenLowerIsBetter(int $control, int $variant, Outcome $outcome, ?NoDecisionReason $reason): void
    {
        $higher = $this->conversion([10_000, $control], [10_000, $variant])->comparisons['green'];
        $lower = $this->conversion([10_000, $control], [10_000, $variant], lowerIsBetter: ['orders'])->comparisons['green'];

        Assert::same($lower->outcome, match ($outcome) {
            Outcome::BetterThanControl => Outcome::WorseThanControl,
            Outcome::WorseThanControl => Outcome::BetterThanControl,
            default => $outcome,
        });
        Assert::same($lower->reason, $reason);
        Assert::equals($lower->difference, $higher->difference);
        Assert::same($lower->lift, $higher->lift);
    }

    public function turnsOnlyTheMetricsNamed(): void
    {
        $plan = new TestPlan(
            control: 'control',
            weights: ['control' => 1, 'green' => 1],
            plannedParticipants: 20_000,
            decidingMetrics: ['orders', 'errors'],
            lowerIsBetter: ['errors'],
        );
        $analysis = new TestAnalysis(plan: $plan, assigned: ['control' => 10_000, 'green' => 10_000]);
        $variants = [new ConversionData('control', 10_000, 200), new ConversionData('green', 10_000, 320)];

        Assert::same($analysis->conversion(metric: 'orders', variants: $variants)->betterThanControl(), ['green']);
        Assert::same($analysis->conversion(metric: 'errors', variants: $variants)->betterThanControl(), []);
        Assert::same(
            $analysis->conversion(metric: 'errors', variants: $variants)->comparisons['green']->outcome,
            Outcome::WorseThanControl,
        );
    }

    public function reportsTheObservedValuesWithTheInterval(): void
    {
        $comparison = $this->conversion([10_000, 200], [10_000, 290])->comparisons['green'];

        Assert::same($comparison->controlValue, 0.02);
        Assert::same($comparison->variantValue, 0.029);
        Assert::same($comparison->effectiveEvents, 245.0);
        Reference::assertClose(actual: $comparison->difference->estimate, expected: 0.009, tolerance: 1e-12);
        Reference::assertClose(actual: $comparison->lift, expected: 0.45, tolerance: 1e-12);
        Assert::true($comparison->difference->lower > 0.0);
        Assert::true($comparison->difference->upper > $comparison->difference->estimate);
    }

    public function givesNoLiftOverNothing(): void
    {
        $comparison = $this->conversion([10_000, 0], [10_000, 100])->comparisons['green'];

        Assert::same($comparison->outcome, Outcome::BetterThanControl);
        Assert::null($comparison->lift);
    }

    public function withholdsTheIntervalWhileThereIsTooLittleData(): void
    {
        $comparison = $this->conversion([500, 20], [500, 30])->comparisons['green'];

        Assert::same($comparison->reason, NoDecisionReason::NotEnoughData);
        Assert::null($comparison->difference);
        Assert::null($comparison->lift);
        Assert::same($comparison->controlValue, 0.04);
        Assert::same($comparison->variantValue, 0.06);
        Assert::same($comparison->effectiveEvents, 25.0);
    }

    public function hasNoValuesBeforeTheFirstParticipant(): void
    {
        $comparison = $this->conversion([0, 0], [0, 0])->comparisons['green'];

        Assert::same($comparison->reason, NoDecisionReason::NotEnoughData);
        Assert::null($comparison->controlValue);
        Assert::null($comparison->variantValue);
    }

    public function givesNoVerdictWhenTheParticipantsAreSplitWrongly(): void
    {
        $report = $this->conversion([10_000, 200], [9_000, 290]);
        $comparison = $report->comparisons['green'];

        Assert::false($report->sampleRatio->passed);
        Assert::same($comparison->outcome, Outcome::SampleRatioMismatch);
        Assert::null($comparison->reason);
        Assert::null($comparison->difference);
        Assert::null($comparison->lift);
        Assert::same($report->betterThanControl(), []);
    }

    public function reportsAWrongSplitBeforeTooLittleData(): void
    {
        $comparison = $this->conversion([1_000, 1], [500, 1])->comparisons['green'];

        Assert::same($comparison->outcome, Outcome::SampleRatioMismatch);
        Assert::null($comparison->reason);
    }

    public function checksTheAssignedParticipantsEvenIfTheMeasuredOnesLookFine(): void
    {
        $report = $this->conversion([5_000, 100], [5_000, 190], assigned: ['control' => 12_000, 'green' => 10_000]);

        Assert::same($report->comparisons['green']->outcome, Outcome::SampleRatioMismatch);
    }

    public function checksTheMeasuredParticipantsEvenIfTheAssignedOnesLookFine(): void
    {
        $report = $this->conversion([12_000, 240], [10_000, 290], assigned: ['control' => 12_000, 'green' => 12_000]);

        Assert::same($report->comparisons['green']->outcome, Outcome::SampleRatioMismatch);
    }

    public function showsTheWorseOfTheTwoSplits(): void
    {
        $assignedWorse = $this->conversion([5_000, 100], [5_000, 100], assigned: ['control' => 10_000, 'green' => 9_600]);
        $measuredWorse = $this->conversion([5_000, 100], [4_700, 100], assigned: ['control' => 10_000, 'green' => 10_000]);

        Assert::true($assignedWorse->sampleRatio->pValue < 1.0);
        Assert::true($measuredWorse->sampleRatio->pValue < 1.0);
        Assert::true($assignedWorse->sampleRatio->passed && $measuredWorse->sampleRatio->passed);
    }

    public function doesNotLetAMetricOutsideThePlanDecide(): void
    {
        $comparison = $this->analysis()->conversion(metric: 'signups', variants: [
            new ConversionData(variant: 'control', participants: 10_000, converted: 200),
            new ConversionData(variant: 'green', participants: 10_000, converted: 290),
        ])->comparisons['green'];

        Assert::same($comparison->outcome, Outcome::NoDecisionYet);
        Assert::same($comparison->reason, NoDecisionReason::MetricDoesNotDecide);
        Assert::true($comparison->difference->lower > 0.0);
    }

    public function saysWhenThePlannedSizeIsReached(): void
    {
        Assert::false($this->conversion([10_000, 200], [9_999, 200])->plannedSizeReached);
        Assert::true($this->conversion([10_000, 200], [10_000, 200])->plannedSizeReached);
        Assert::true($this->conversion([10_100, 200], [10_000, 200])->plannedSizeReached);
    }

    public function leavesTheRevenuePartOfAConversionReportEmpty(): void
    {
        $report = $this->conversion([10_000, 200], [10_000, 200]);

        Assert::same($report->metric, 'orders');
        Assert::same($report->revenue, []);
        Assert::same($report->problems, []);
        Assert::same(array_keys($report->comparisons), ['green']);
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('revenueReferenceProvider')]
    public function agreesWithTheReferenceForRevenue(array $case): void
    {
        $report = $this->revenue($this->fromReference('control', $case['control']), $this->fromReference('green', $case['variant']), $case);
        $comparison = $report->comparisons['green'];

        $tolerance = 1e-10 * max(1.0, abs($comparison->controlValue));
        Reference::assertClose(actual: $comparison->difference->lower, expected: $case['mean']['lower'], tolerance: $tolerance);
        Reference::assertClose(actual: $comparison->difference->upper, expected: $case['mean']['upper'], tolerance: $tolerance);
        Reference::assertClose(actual: $comparison->lift, expected: $case['lift'], tolerance: 1e-10);

        $orderValue = $report->revenue['green']->averageOrderValueDifference;
        $tolerance = 1e-10 * abs($report->revenue['control']->averageOrderValue);
        Reference::assertClose(actual: $orderValue->lower, expected: $case['averageOrderValue']['lower'], tolerance: $tolerance);
        Reference::assertClose(actual: $orderValue->upper, expected: $case['averageOrderValue']['upper'], tolerance: $tolerance);
        Assert::null($report->revenue['control']->averageOrderValueDifference);
    }

    public static function revenueReferenceProvider(): iterable
    {
        foreach (Reference::cases('revenues') as $case) {
            yield $case['name'] => [$case];
        }
    }

    public function decidesNothingWhenEverybodyPaysTheSame(): void
    {
        $shoppers = array_fill(0, count: 100, value: [1_000, 1]);
        $report = $this->analysis()->revenue(metric: 'orders', variants: [
            Shoppers::sums(variant: 'control', shoppers: $shoppers),
            Shoppers::sums(variant: 'green', shoppers: $shoppers),
        ], problems: []);
        $comparison = $report->comparisons['green'];

        Assert::same([$comparison->difference->lower, $comparison->difference->upper], [0.0, 0.0]);
        Assert::same($comparison->reason, NoDecisionReason::IntervalCoversZero);
    }

    public function rejectsRevenueGivenTwice(): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage('Variant "green" is given twice');

        $this->analysis()->revenue(metric: 'orders', variants: [
            Shoppers::sums('control', []),
            Shoppers::sums('green', []),
            Shoppers::sums('green', []),
        ], problems: []);
    }

    public function explainsTheRevenueOfEveryVariant(): void
    {
        $report = $this->analysis()->revenue(metric: 'orders', variants: [
            $this->shop('control', net: 90_000, gross: 100_000, refunds: 10_000),
            $this->shop('green', net: 80_000, gross: 160_000, refunds: 80_000),
        ], problems: []);
        $summary = $report->revenue['green'];

        Assert::same(array_keys($report->revenue), ['control', 'green']);
        Assert::same([$summary->gross, $summary->refunds, $summary->net, $summary->orders], [160_000, 80_000, 80_000, 100]);
        Assert::same($summary->refundRate, 0.5);
        Assert::same($summary->averageOrderValue, 800.0);
        Assert::same($report->revenue['control']->refundRate, 0.1);
    }

    public function doesNotLetGrossRevenueWin(): void
    {
        // sells twice as much, but more than half of it comes back
        $report = $this->analysis()->revenue(metric: 'orders', variants: [
            $this->shop('control', net: 90_000, gross: 90_000, refunds: 0),
            $this->shop('green', net: 85_000, gross: 180_000, refunds: 95_000),
        ], problems: []);

        Assert::same($report->comparisons['green']->outcome, Outcome::NoDecisionYet);
        Assert::same($report->comparisons['green']->reason, NoDecisionReason::IntervalCoversZero);
    }

    /**
     * A preliminary sum is one of them: the variant below would be called better on amounts that are not final.
     */
    #[DataProvider('problemProvider')]
    public function givesNoMoneyVerdictWhenTheAmountsAreBroken(DataProblem $problem, string $shown): void
    {
        $variants = [
            $this->shop('control', net: 50_000, gross: 50_000, refunds: 0),
            $this->shop('green', net: 200_000, gross: 200_000, refunds: 0),
        ];

        $sound = $this->analysis()->revenue(metric: 'orders', variants: $variants, problems: []);
        $broken = $this->analysis()->revenue(metric: 'orders', variants: $variants, problems: [$problem]);

        Assert::same($sound->comparisons['green']->outcome, Outcome::BetterThanControl);
        Assert::instanceOf($sound->revenue['green']->averageOrderValueDifference, Interval::class);
        Assert::same($broken->comparisons['green']->outcome, Outcome::NoDecisionYet);
        Assert::same($broken->comparisons['green']->reason, NoDecisionReason::DataProblem);
        Assert::null($broken->comparisons['green']->difference);
        Assert::null($broken->comparisons['green']->lift);
        Assert::null($broken->revenue['green']->averageOrderValueDifference);
        Assert::same($broken->problems, [$problem]);
        Assert::same($broken->betterThanControl(), []);
        Assert::same(json_decode(json_encode($broken, flags: \JSON_THROW_ON_ERROR), associative: true)['problems'], [$shown]);
    }

    public static function problemProvider(): iterable
    {
        yield 'two currencies' => [DataProblem::MixedCurrencies, 'mixed_currencies'];
        yield 'orders without an amount' => [DataProblem::MissingAmounts, 'missing_amounts'];
        yield 'more returned than paid' => [DataProblem::RefundsAboveOrders, 'refunds_above_orders'];
        yield 'refunds are not taken off yet' => [DataProblem::PreliminaryAmounts, 'preliminary_amounts'];
    }

    public function findsRefundsAboveTheRevenueItself(): void
    {
        $control = $this->shop('control', net: 200_000, gross: 200_000, refunds: 0);
        $broken = $this->shop('green', net: -50_000, gross: 50_000, refunds: 100_000);

        $found = $this->analysis()->revenue(metric: 'orders', variants: [$control, $broken], problems: []);
        $reported = $this->analysis()->revenue(metric: 'orders', variants: [$control, $broken], problems: [DataProblem::RefundsAboveOrders]);
        $everythingReturned = $this->analysis()->revenue(metric: 'orders', variants: [
            $control,
            $this->shop('green', net: 0, gross: 50_000, refunds: 50_000, orders: 0),
        ], problems: []);

        Assert::same($found->comparisons['green']->reason, NoDecisionReason::DataProblem);
        Assert::same($found->problems, [DataProblem::RefundsAboveOrders]);
        Assert::same($reported->problems, [DataProblem::RefundsAboveOrders]);
        Assert::same($everythingReturned->problems, []);
        Assert::same($everythingReturned->comparisons['green']->outcome, Outcome::WorseThanControl);
    }

    public function survivesAShopWithoutSales(): void
    {
        $empty = static fn(string $variant): RevenueData => new RevenueData(
            variant: $variant,
            participants: 100,
            gross: 0,
            refunds: 0,
            net: 0,
            netSquares: 0.0,
            orders: 0,
            orderSquares: 0.0,
            netOrderProducts: 0.0,
        );
        $report = $this->analysis()->revenue(metric: 'orders', variants: [$empty('control'), $empty('green')], problems: []);

        Assert::same($report->comparisons['green']->reason, NoDecisionReason::NotEnoughData);
        Assert::same($report->comparisons['green']->variantValue, 0.0);
        Assert::null($report->revenue['green']->refundRate);
        Assert::null($report->revenue['green']->averageOrderValue);
        Assert::null($report->revenue['green']->averageOrderValueDifference);
    }

    #[DataProvider('fewOrdersProvider')]
    public function comparesOrderValuesOnlyWhenBothVariantsHaveOrders(int $control, int $variant, bool $comparable): void
    {
        $report = $this->analysis()->revenue(metric: 'orders', variants: [
            $this->shop('control', net: $control * 900, gross: $control * 900, refunds: 0, orders: $control),
            $this->shop('green', net: $variant * 900, gross: $variant * 900, refunds: 0, orders: $variant),
        ], problems: []);

        Assert::instanceOf($report->comparisons['green']->difference, Interval::class);
        Assert::same($report->revenue['green']->averageOrderValueDifference instanceof Interval, $comparable);
    }

    public static function fewOrdersProvider(): iterable
    {
        yield 'enough' => [200, 30, true];
        yield 'few in the variant' => [200, 29, false];
        yield 'few in the control' => [29, 200, false];
        yield 'none in the variant' => [200, 0, false];
    }

    /**
     * @param array<array-key, int> $assigned
     */
    #[DataProvider('invalidAssignedProvider')]
    public function rejectsIncompleteAssignments(array $assigned, string $message): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage($message);

        new TestAnalysis(plan: $this->plan(), assigned: $assigned);
    }

    public static function invalidAssignedProvider(): iterable
    {
        $incomplete = 'Every variant of the plan is needed, one without participants too; missing: [%s], not in the plan: [%s]';

        yield 'missing' => [['control' => 10], sprintf($incomplete, 'green', '')];
        yield 'unknown' => [['control' => 10, 'green' => 10, 'red' => 10, 'blue' => 1], sprintf($incomplete, '', 'red, blue')];
        yield 'misspelled' => [['control' => 10, 'Green' => 10], sprintf($incomplete, 'green', 'Green')];
        yield 'negative' => [['control' => 10, 'green' => -1], 'Assigned participants of variant "green" must not be negative'];
    }

    /**
     * @param list<ConversionData> $variants
     */
    #[DataProvider('invalidVariantsProvider')]
    public function rejectsVariantsThatDoNotMatchThePlan(array $variants, string $message): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage($message);

        $this->analysis()->conversion(metric: 'orders', variants: $variants);
    }

    public static function invalidVariantsProvider(): iterable
    {
        $control = new ConversionData(variant: 'control', participants: 10, converted: 1);
        $green = new ConversionData(variant: 'green', participants: 10, converted: 1);

        yield 'missing' => [[$control], 'Every variant of the plan is needed, one without participants too; missing: [green], not in the plan: []'];
        yield 'unknown' => [
            [$control, $green, new ConversionData(variant: 'red', participants: 0, converted: 0)],
            'Every variant of the plan is needed, one without participants too; missing: [], not in the plan: [red]',
        ];
        yield 'twice' => [[$control, $green, $green], 'Variant "green" is given twice'];
        yield 'more than assigned' => [
            [$control, new ConversionData(variant: 'green', participants: 12_001, converted: 1)],
            'Variant "green" has more participants than were assigned to it',
        ];
    }

    public function rejectsRevenueOfUnknownVariants(): void
    {
        Expect::exception(\InvalidArgumentException::class)
            ->withMessage('Every variant of the plan is needed, one without participants too; missing: [green], not in the plan: []');

        $this->analysis()->revenue(metric: 'orders', variants: [Shoppers::sums('control', [])], problems: []);
    }

    public function supportsNumericVariantNames(): void
    {
        $plan = new TestPlan(control: '0', weights: ['0' => 1, '1' => 1], plannedParticipants: 20_000, decidingMetrics: ['orders']);
        $report = (new TestAnalysis(plan: $plan, assigned: [10_000, 10_000]))->conversion(metric: 'orders', variants: [
            new ConversionData(variant: '1', participants: 10_000, converted: 290),
            new ConversionData(variant: '0', participants: 10_000, converted: 200),
        ]);

        Assert::same($report->betterThanControl(), ['1']);
    }

    #[Property(runs: 200)]
    public function doesNotDependOnTheOrderOfVariants(int $participants, float $controlRate, float $greenRate, float $redRate): void
    {
        $plan = new TestPlan(control: 'control', weights: ['control' => 1, 'green' => 1, 'red' => 1], plannedParticipants: 30_000, decidingMetrics: ['orders']);
        $reversed = new TestPlan(control: 'control', weights: ['red' => 1, 'green' => 1, 'control' => 1], plannedParticipants: 30_000, decidingMetrics: ['orders']);
        $assigned = ['control' => $participants, 'green' => $participants, 'red' => $participants];
        $data = [
            new ConversionData(variant: 'control', participants: $participants, converted: (int) ($participants * $controlRate)),
            new ConversionData(variant: 'green', participants: $participants, converted: (int) ($participants * $greenRate)),
            new ConversionData(variant: 'red', participants: $participants, converted: (int) ($participants * $redRate)),
        ];

        $report = (new TestAnalysis(plan: $plan, assigned: $assigned))->conversion(metric: 'orders', variants: $data);
        $other = (new TestAnalysis(plan: $reversed, assigned: array_reverse($assigned)))->conversion(metric: 'orders', variants: array_reverse($data));

        Assert::equals($other->comparisons['green'], $report->comparisons['green']);
        Assert::equals($other->comparisons['red'], $report->comparisons['red']);
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function doesNotDependOnTheOrderOfVariantsGenerators(): array
    {
        return [
            'participants' => Gen::intBetween(0, 50_000),
            'controlRate' => Gen::floatBetween(0.0, 0.1),
            'greenRate' => Gen::floatBetween(0.0, 0.1),
            'redRate' => Gen::floatBetween(0.0, 0.1),
        ];
    }

    #[Property(runs: 300)]
    public function mirrorsTheIntervalWhenTheVariantsSwapPlaces(int $participants, float $rate, float $otherRate): void
    {
        $here = [$participants, (int) ($participants * $rate)];
        $there = [$participants, (int) ($participants * $otherRate)];

        $straight = $this->conversion($here, $there)->comparisons['green'];
        $mirrored = $this->conversion($there, $here)->comparisons['green'];

        Classify::cover(condition: $straight->outcome === Outcome::BetterThanControl, label: 'better', minPercent: 5);
        Classify::cover(condition: $straight->outcome === Outcome::WorseThanControl, label: 'worse', minPercent: 5);
        Classify::cover(condition: $straight->outcome === Outcome::NoDecisionYet, label: 'undecided', minPercent: 5);

        Assert::same($mirrored->outcome, match ($straight->outcome) {
            Outcome::BetterThanControl => Outcome::WorseThanControl,
            Outcome::WorseThanControl => Outcome::BetterThanControl,
            default => $straight->outcome,
        });
        Assert::same($mirrored->reason, $straight->reason);
        Assert::same($mirrored->difference?->lower, $straight->difference instanceof Interval ? -$straight->difference->upper : null);
        Assert::same($mirrored->difference?->upper, $straight->difference instanceof Interval ? -$straight->difference->lower : null);
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function mirrorsTheIntervalWhenTheVariantsSwapPlacesGenerators(): array
    {
        return [
            'participants' => Gen::intBetween(100, 12_000),
            'rate' => Gen::floatBetween(0.0, 0.1),
            'otherRate' => Gen::floatBetween(0.0, 0.1),
        ];
    }

    #[Property(runs: 200)]
    public function narrowsWithMoreDataAtTheSameRates(int $converted, int $otherConverted, int $factor): void
    {
        $small = $this->conversion([1_000, $converted], [1_000, $otherConverted])->comparisons['green'];
        $large = $this->conversion([1_000 * $factor, $converted * $factor], [1_000 * $factor, $otherConverted * $factor])->comparisons['green'];

        Assert::true($this->width($large) < $this->width($small));
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function narrowsWithMoreDataAtTheSameRatesGenerators(): array
    {
        return [
            'converted' => Gen::intBetween(30, 970),
            'otherConverted' => Gen::intBetween(30, 970),
            'factor' => Gen::intBetween(2, 12),
        ];
    }

    /**
     * @param list<array{int, int}> $control
     * @param list<array{int, int}> $variant
     */
    #[Property(runs: 200, generators: [ShopperGenerators::class, 'pair'])]
    public function doesNotDependOnTheUnitOfMoney(array $control, array $variant, int $scale): void
    {
        $plan = new TestPlan(
            control: 'control',
            weights: ['control' => \count($control), 'green' => \count($variant)],
            plannedParticipants: 200,
            decidingMetrics: ['revenue'],
        );
        $analysis = new TestAnalysis(plan: $plan, assigned: ['control' => \count($control), 'green' => \count($variant)]);
        $report = static fn(int $scale): Report => $analysis->revenue(metric: 'revenue', variants: [
            Shoppers::sums(variant: 'control', shoppers: $control, scale: $scale),
            Shoppers::sums(variant: 'green', shoppers: $variant, scale: $scale),
        ], problems: []);

        $plain = $report(1)->comparisons['green'];
        $scaled = $report($scale)->comparisons['green'];

        Classify::when(condition: $plain->difference instanceof Interval, label: 'interval');
        Assert::same($scaled->outcome, $plain->outcome);
        Assert::same($scaled->reason, $plain->reason);

        if ($plain->difference instanceof Interval) {
            Reference::assertClose(actual: $scaled->difference->lower / $scale, expected: $plain->difference->lower, tolerance: 1e-7);
            Reference::assertClose(actual: $scaled->difference->upper / $scale, expected: $plain->difference->upper, tolerance: 1e-7);
        }
    }

    private function width(Comparison $comparison): float
    {
        return $comparison->difference->upper - $comparison->difference->lower;
    }

    private function plan(array $lowerIsBetter = []): TestPlan
    {
        return new TestPlan(control: 'control', weights: ['control' => 1, 'green' => 1], plannedParticipants: 20_000, decidingMetrics: ['orders'], lowerIsBetter: $lowerIsBetter);
    }

    private function analysis(): TestAnalysis
    {
        return new TestAnalysis(plan: $this->plan(), assigned: ['control' => 12_000, 'green' => 12_000]);
    }

    /**
     * @param array{int, int} $control participants and converted
     * @param array{int, int} $variant participants and converted
     * @param ?array<string, int> $assigned
     */
    private function conversion(array $control, array $variant, ?array $assigned = null, array $lowerIsBetter = []): Report
    {
        return (new TestAnalysis(plan: $this->plan($lowerIsBetter), assigned: $assigned ?? ['control' => $control[0], 'green' => $variant[0]]))
            ->conversion(metric: 'orders', variants: [new ConversionData('control', ...$control), new ConversionData('green', ...$variant)]);
    }

    /**
     * @param array<string, mixed> $case
     */
    private function revenue(RevenueData $control, RevenueData $variant, array $case): Report
    {
        $plan = new TestPlan(
            control: 'control',
            weights: ['control' => $control->participants, 'green' => $variant->participants],
            plannedParticipants: (int) $case['pairPlanned'],
            decidingMetrics: ['revenue'],
            errorLevel: $case['errorLevel'],
        );

        return (new TestAnalysis(plan: $plan, assigned: ['control' => $control->participants, 'green' => $variant->participants]))
            ->revenue(metric: 'revenue', variants: [$control, $variant], problems: []);
    }

    /**
     * @param array<string, int|float> $sums
     */
    private function fromReference(string $variant, array $sums): RevenueData
    {
        return new RevenueData(
            variant: $variant,
            participants: $sums['participants'],
            gross: $sums['net'],
            refunds: 0,
            net: $sums['net'],
            netSquares: $sums['netSquares'],
            orders: $sums['orders'],
            orderSquares: $sums['orderSquares'],
            netOrderProducts: $sums['products'],
        );
    }

    /**
     * 5000 participants, equal orders by different people.
     */
    private function shop(string $variant, int $net, int $gross, int $refunds, int $orders = 100): RevenueData
    {
        return new RevenueData(
            variant: $variant,
            participants: 5_000,
            gross: $gross,
            refunds: $refunds,
            net: $net,
            netSquares: $orders === 0 ? 0.0 : $net ** 2 / $orders,
            orders: $orders,
            orderSquares: $orders,
            netOrderProducts: $orders === 0 ? 0.0 : $net,
        );
    }
}
