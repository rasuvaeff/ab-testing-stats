<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests;

use Rasuvaeff\AbTesting\Stats\Math\SampleSize;
use Rasuvaeff\AbTesting\Stats\TestPlan;
use Rasuvaeff\AbTesting\Stats\Tests\Support\Reference;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(TestPlan::class)]
#[Covers(SampleSize::class)]
final class TestPlanTest
{
    public function splitsTheErrorLevelOverVariantsAndDecidingMetrics(): void
    {
        $plan = new TestPlan(
            control: 'control',
            weights: ['control' => 1, 'green' => 1, 'red' => 1, 'blue' => 1],
            plannedParticipants: 1_000,
            decidingMetrics: ['orders', 'revenue'],
            errorLevel: 0.06,
        );

        Assert::same($plan->comparisonErrorLevel(), 0.01);
        Assert::same($plan->comparedVariants(), ['green', 'red', 'blue']);
    }

    public function declaresFivePercentByDefault(): void
    {
        Assert::same($this->plan()->errorLevel, 0.05);
        Assert::same($this->plan()->comparisonErrorLevel(), 0.05);
    }

    public function splitsThePlannedParticipantsByWeight(): void
    {
        $plan = $this->plan(weights: ['control' => 7, 'green' => 2.0, 'red' => 1], plannedParticipants: 101);

        Assert::same($plan->participantsPerVariant(), ['control' => 71, 'green' => 21, 'red' => 11]);
        Assert::same($plan->share('green'), 0.2);
        Assert::same($this->plan(plannedParticipants: 100)->participantsPerVariant(), ['control' => 50, 'green' => 50]);
    }

    public function acceptsNumericVariantNames(): void
    {
        $plan = $this->plan(control: '0', weights: ['0' => 1, '1' => 3]);

        Assert::same($plan->comparedVariants(), ['1']);
        Assert::same($plan->share('1'), 0.75);
    }

    public function acceptsTheSmallestPlanAndTheOutermostErrorLevels(): void
    {
        Assert::same($this->plan(plannedParticipants: 1)->plannedParticipants, 1);
        Assert::same($this->plan(errorLevel: 0.499)->errorLevel, 0.499);
        Assert::same($this->plan(errorLevel: 1e-9)->errorLevel, 1e-9);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('invalidProvider')]
    public function rejectsAnImpossiblePlan(array $arguments, string $message): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage($message);

        $this->plan(...$arguments);
    }

    public static function invalidProvider(): iterable
    {
        $weights = 'Weights must contain the control "control" and at least one more variant';
        $metrics = 'Deciding metrics must be a non-empty list of different names';
        $lower = 'Metrics where lower is better must be different names from the deciding metrics';

        yield 'no control' => [['weights' => ['red' => 1, 'green' => 1]], $weights];
        yield 'control alone' => [['weights' => ['control' => 1]], $weights];
        yield 'zero weight' => [['weights' => ['control' => 1, 'green' => 0]], 'Weight of variant "green" must be a positive number'];
        yield 'negative weight' => [['weights' => ['control' => -1, 'green' => 1]], 'Weight of variant "control" must be a positive number'];
        yield 'infinite weight' => [['weights' => ['control' => 1, 'green' => \INF]], 'Weight of variant "green" must be a positive number'];
        yield 'not a number' => [['weights' => ['control' => 1, 'green' => \NAN]], 'Weight of variant "green" must be a positive number'];
        yield 'nobody planned' => [['plannedParticipants' => 0], 'Planned participants must be positive, got 0'];
        yield 'no metrics' => [['decidingMetrics' => []], $metrics];
        yield 'the same metric twice' => [['decidingMetrics' => ['orders', 'orders']], $metrics];
        yield 'a direction for a metric that does not decide' => [['lowerIsBetter' => ['error']], $lower];
        yield 'a direction given twice' => [['lowerIsBetter' => ['orders', 'orders']], $lower];
        yield 'zero error level' => [['errorLevel' => 0.0], 'Error level must be between 0 and 0.5, got 0'];
        yield 'confidence instead of error' => [['errorLevel' => 0.95], 'Error level must be between 0 and 0.5, got 0.95'];
        yield 'half' => [['errorLevel' => 0.5], 'Error level must be between 0 and 0.5, got 0.5'];
        yield 'error level is not a number' => [['errorLevel' => \NAN], 'Error level must be between 0 and 0.5, got NaN'];
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('conversionPlanProvider')]
    public function sizesAConversionTestLikeTheReference(array $case): void
    {
        $plan = TestPlan::forConversion(
            control: 'v0',
            weights: self::weights($case['weights']),
            decidingMetrics: ['orders'],
            baselineRate: $case['rate'],
            minimalLift: $case['lift'],
            power: $case['power'],
            errorLevel: $case['errorLevel'],
        );

        $this->assertRoundedUp($plan->plannedParticipants, $case['total']);
        Assert::same($plan->errorLevel, $case['errorLevel']);
        Assert::same($plan->control, 'v0');
        Assert::same($plan->weights, self::weights($case['weights']));
        Assert::same($plan->decidingMetrics, ['orders']);
    }

    public static function conversionPlanProvider(): iterable
    {
        foreach (Reference::cases('conversionPlans') as $case) {
            yield sprintf('%s: %g + %g%%', implode('/', $case['weights']), $case['rate'], 100 * $case['lift']) => [$case];
        }
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('revenuePlanProvider')]
    public function sizesARevenueTestLikeTheReference(array $case): void
    {
        $plan = TestPlan::forRevenue(
            control: 'v0',
            weights: self::weights($case['weights']),
            decidingMetrics: ['revenue'],
            baselineMean: $case['mean'],
            standardDeviation: $case['deviation'],
            minimalLift: $case['lift'],
            power: $case['power'],
            errorLevel: $case['errorLevel'],
        );

        $this->assertRoundedUp($plan->plannedParticipants, $case['total']);
        Assert::same($plan->errorLevel, $case['errorLevel']);
    }

    public static function revenuePlanProvider(): iterable
    {
        foreach (Reference::cases('revenuePlans') as $case) {
            yield sprintf('%s: %g + %g%%', implode('/', $case['weights']), $case['mean'], 100 * $case['lift']) => [$case];
        }
    }

    public function plansForEightyPercentPowerAndFivePercentErrorByDefault(): void
    {
        $conversion = ['control' => 'control', 'weights' => ['control' => 1, 'green' => 1], 'decidingMetrics' => ['orders'], 'baselineRate' => 0.02, 'minimalLift' => 0.1];
        $revenue = ['control' => 'control', 'weights' => ['control' => 1, 'green' => 1], 'decidingMetrics' => ['orders'], 'baselineMean' => 5.0, 'standardDeviation' => 50.0, 'minimalLift' => 0.1];

        Assert::equals(TestPlan::forConversion(...$conversion), TestPlan::forConversion(...$conversion, power: 0.8, errorLevel: 0.05));
        Assert::equals(TestPlan::forRevenue(...$revenue), TestPlan::forRevenue(...$revenue, power: 0.8, errorLevel: 0.05));
    }

    public function asksForMoreParticipantsWhenMoreMetricsDecide(): void
    {
        $plan = static fn(array $metrics): int => TestPlan::forConversion(
            control: 'control',
            weights: ['control' => 1, 'green' => 1],
            decidingMetrics: $metrics,
            baselineRate: 0.02,
            minimalLift: 0.1,
        )->plannedParticipants;

        Assert::true($plan(['orders', 'revenue']) > $plan(['orders']));
    }

    /**
     * 3% -> 2.7% has less variance than 3% -> 3.3%, so the size is not the same with the sign turned.
     */
    public function sizesAFallOfAMetricWhereLowerIsBetter(): void
    {
        $plan = fn(float $lift, array $lowerIsBetter): TestPlan => TestPlan::forConversion(
            control: 'control',
            weights: ['control' => 1, 'green' => 1],
            decidingMetrics: ['orders', 'errors'],
            baselineRate: 0.03,
            minimalLift: $lift,
            lowerIsBetter: $lowerIsBetter,
        );
        $rise = $plan(0.1, ['errors']);
        $fall = $plan(-0.1, ['errors']);

        Assert::same($fall->lowerIsBetter, ['errors']);
        Assert::same($rise->plannedParticipants, $plan(0.1, [])->plannedParticipants);
        // the sizes differ as the sums of the two variances do
        Reference::assertClose(
            actual: $fall->plannedParticipants / $rise->plannedParticipants,
            expected: (0.03 * 0.97 + 0.027 * 0.973) / (0.03 * 0.97 + 0.033 * 0.967),
            tolerance: 1e-5,
        );
    }

    public function passesTheDirectionThroughARevenuePlan(): void
    {
        $plan = TestPlan::forRevenue(
            control: 'control',
            weights: ['control' => 1, 'green' => 1],
            decidingMetrics: ['revenue', 'errors'],
            baselineMean: 10.0,
            standardDeviation: 20.0,
            minimalLift: 0.1,
            lowerIsBetter: ['errors'],
        );

        Assert::same($plan->lowerIsBetter, ['errors']);
        Assert::same($this->plan()->lowerIsBetter, []);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('invalidConversionPlanProvider')]
    public function rejectsAnImpossibleConversionPlan(array $arguments, string $message): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage($message);

        TestPlan::forConversion(...[
            'control' => 'control',
            'weights' => ['control' => 1, 'green' => 1],
            'decidingMetrics' => ['orders'],
            'baselineRate' => 0.1,
            'minimalLift' => 0.1,
            ...$arguments,
        ]);
    }

    public static function invalidConversionPlanProvider(): iterable
    {
        $rates = 'Baseline rate must be positive and minimal lift must give another rate between 0 and 1, got %s and %s';
        $sign = 'Minimal lift must be positive, or negative for a metric where lower is better';

        yield 'no conversions' => [['baselineRate' => 0.0], sprintf($rates, 0, 0.1)];
        yield 'no lift' => [['minimalLift' => 0.0], sprintf($rates, 0.1, 0)];
        yield 'everyone converts' => [['baselineRate' => 0.5, 'minimalLift' => 1.0], sprintf($rates, 0.5, 1)];
        yield 'not a number' => [['baselineRate' => \NAN], sprintf($rates, 'NaN', 0.1)];
        yield 'nobody is left' => [['minimalLift' => -1.0, 'lowerIsBetter' => ['orders']], sprintf($rates, 0.1, -1)];
        yield 'a fall of a metric that should rise' => [['minimalLift' => -0.1], $sign];
        yield 'a rise of a metric that should fall' => [['lowerIsBetter' => ['orders']], $sign];
        yield 'power of one' => [['power' => 1.0], 'Power must be at least 0.5 and below 1, got 1'];
        yield 'power below a coin' => [['power' => 0.49], 'Power must be at least 0.5 and below 1, got 0.49'];
        yield 'unreachable lift' => [['minimalLift' => 1e-8], 'Minimal lift is too small to be found by any realistic test'];
        yield 'bad weights' => [['weights' => ['control' => 1, 'green' => 0]], 'Weight of variant "green" must be a positive number'];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('invalidRevenuePlanProvider')]
    public function rejectsAnImpossibleRevenuePlan(array $arguments, string $message): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage($message);

        TestPlan::forRevenue(...[
            'control' => 'control',
            'weights' => ['control' => 1, 'green' => 1],
            'decidingMetrics' => ['revenue'],
            'baselineMean' => 10.0,
            'standardDeviation' => 20.0,
            'minimalLift' => 0.1,
            ...$arguments,
        ]);
    }

    public static function invalidRevenuePlanProvider(): iterable
    {
        $numbers = 'Baseline mean, standard deviation and minimal lift must be positive, got %s, %s and %s';

        yield 'no revenue' => [['baselineMean' => 0.0], sprintf($numbers, 0, 20, 0.1)];
        yield 'no spread' => [['standardDeviation' => 0.0], sprintf($numbers, 10, 0, 0.1)];
        yield 'no lift' => [['minimalLift' => 0.0], sprintf($numbers, 10, 20, 0)];
        yield 'not a number' => [['standardDeviation' => \NAN], sprintf($numbers, 10, 'NaN', 0.1)];
    }

    public function acceptsTheLowestPower(): void
    {
        $plan = TestPlan::forConversion(
            control: 'control',
            weights: ['control' => 1, 'green' => 1],
            decidingMetrics: ['orders'],
            baselineRate: 0.1,
            minimalLift: 0.1,
            power: 0.5,
        );

        Assert::true($plan->plannedParticipants > 0);
    }

    /**
     * @param array<array-key, int|float> $weights
     * @param list<string> $decidingMetrics
     */
    private function plan(
        string $control = 'control',
        array $weights = ['control' => 1, 'green' => 1],
        int $plannedParticipants = 10_000,
        array $decidingMetrics = ['orders'],
        float $errorLevel = 0.05,
        array $lowerIsBetter = [],
    ): TestPlan {
        return $errorLevel === 0.05 && $lowerIsBetter === []
            ? new TestPlan(control: $control, weights: $weights, plannedParticipants: $plannedParticipants, decidingMetrics: $decidingMetrics)
            : new TestPlan(
                control: $control,
                weights: $weights,
                plannedParticipants: $plannedParticipants,
                decidingMetrics: $decidingMetrics,
                errorLevel: $errorLevel,
                lowerIsBetter: $lowerIsBetter,
            );
    }

    /**
     * @param list<int> $weights
     *
     * @return array<string, int>
     */
    private static function weights(array $weights): array
    {
        return array_combine(array_map(static fn(int $index): string => 'v' . $index, array_keys($weights)), $weights);
    }

    /**
     * The reference solves an equation numerically, so an answer next to a whole number may round either way.
     */
    private function assertRoundedUp(int $actual, float $expected): void
    {
        Assert::true($actual >= $expected - 1e-6 * $expected && $actual <= $expected * (1 + 1e-9) + 1, sprintf('%d for %.6f', $actual, $expected));
        Reference::assertRelativelyClose(actual: $actual, expected: ceil($expected - 1e-9 * $expected), tolerance: 1e-9);
    }
}
