<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

use Rasuvaeff\AbTesting\Stats\Math\SampleSize;

/**
 * Everything that has to be fixed before the first participant enters. Store it with the test: a plan
 * changed after looking at the results voids the error level.
 *
 * @api
 */
final readonly class TestPlan
{
    /**
     * @param array<array-key, int|float> $weights variant name => weight, the control included
     * @param int $plannedParticipants participants of the whole test, all variants together
     * @param list<string> $decidingMetrics names of the metrics that may call a variant better or worse
     * @param float $errorLevel chance that a test of identical variants ever calls any of them better or worse
     * @param list<string> $lowerIsBetter deciding metrics where a smaller value is the improvement, such as errors or unsubscribes
     */
    public function __construct(
        public string $control,
        public array $weights,
        public int $plannedParticipants,
        public array $decidingMetrics,
        public float $errorLevel = 0.05,
        public array $lowerIsBetter = [],
    ) {
        if (!isset($weights[$control]) || \count($weights) < 2) {
            throw new \InvalidArgumentException(sprintf('Weights must contain the control "%s" and at least one more variant', $control));
        }

        foreach ($weights as $variant => $weight) {
            if ($weight <= 0 || !is_finite($weight)) {
                throw new \InvalidArgumentException(sprintf('Weight of variant "%s" must be a positive number', $variant));
            }
        }

        if ($plannedParticipants < 1) {
            throw new \InvalidArgumentException(sprintf('Planned participants must be positive, got %d', $plannedParticipants));
        }

        if ($decidingMetrics === [] || \count(array_unique($decidingMetrics)) !== \count($decidingMetrics)) {
            throw new \InvalidArgumentException('Deciding metrics must be a non-empty list of different names');
        }

        if (!($errorLevel > 0.0 && $errorLevel < 0.5)) {
            throw new \InvalidArgumentException(sprintf('Error level must be between 0 and 0.5, got %g', $errorLevel));
        }

        if (\count(array_unique($lowerIsBetter)) !== \count($lowerIsBetter) || array_diff($lowerIsBetter, $decidingMetrics) !== []) {
            throw new \InvalidArgumentException('Metrics where lower is better must be different names from the deciding metrics');
        }
    }

    /**
     * Plan sized to find a given improvement of a conversion rate.
     *
     * @param array<array-key, int|float> $weights variant name => weight, the control included
     * @param list<string> $decidingMetrics names of the metrics that may call a variant better or worse
     * @param float $baselineRate conversion rate of the control, 0.03 for 3%
     * @param float $minimalLift smallest relative change worth finding, 0.1 for 3% -> 3.3%;
     *     negative for a metric where lower is better, -0.1 for 3% -> 2.7%
     * @param float $power chance to find an improvement of exactly that size by the planned end, for one variant
     * @param list<string> $lowerIsBetter deciding metrics where a smaller value is the improvement, such as errors or unsubscribes
     */
    public static function forConversion(
        string $control,
        array $weights,
        array $decidingMetrics,
        float $baselineRate,
        float $minimalLift,
        float $power = 0.8,
        float $errorLevel = 0.05,
        array $lowerIsBetter = [],
    ): self {
        $improvedRate = $baselineRate * (1.0 + $minimalLift);

        if (!($baselineRate > 0.0 && $minimalLift !== 0.0 && $improvedRate > 0.0 && $improvedRate < 1.0)) {
            throw new \InvalidArgumentException(sprintf(
                'Baseline rate must be positive and minimal lift must give another rate between 0 and 1, got %g and %g',
                $baselineRate,
                $minimalLift,
            ));
        }

        $middleRate = ($baselineRate + $improvedRate) / 2.0;

        return self::sized(
            control: $control,
            weights: $weights,
            decidingMetrics: $decidingMetrics,
            errorLevel: $errorLevel,
            lowerIsBetter: $lowerIsBetter,
            power: $power,
            controlVariance: $baselineRate * (1.0 - $baselineRate),
            variantVariance: $improvedRate * (1.0 - $improvedRate),
            difference: $improvedRate - $baselineRate,
            eventsPerParticipant: min($middleRate, 1.0 - $middleRate),
        );
    }

    /**
     * Plan sized to find a given improvement of net revenue per participant.
     *
     * @param array<array-key, int|float> $weights variant name => weight, the control included
     * @param list<string> $decidingMetrics names of the metrics that may call a variant better or worse
     * @param float $baselineMean net revenue per participant of the control, those who bought nothing included
     * @param float $standardDeviation its standard deviation over the same participants
     * @param float $minimalLift smallest relative improvement worth finding, 0.1 for 10%
     * @param float $power chance to find an improvement of exactly that size by the planned end, for one variant
     * @param list<string> $lowerIsBetter deciding metrics where a smaller value is the improvement, such as errors or unsubscribes
     */
    public static function forRevenue(
        string $control,
        array $weights,
        array $decidingMetrics,
        float $baselineMean,
        float $standardDeviation,
        float $minimalLift,
        float $power = 0.8,
        float $errorLevel = 0.05,
        array $lowerIsBetter = [],
    ): self {
        if (!($baselineMean > 0.0 && $standardDeviation > 0.0 && $minimalLift > 0.0)) {
            throw new \InvalidArgumentException(sprintf(
                'Baseline mean, standard deviation and minimal lift must be positive, got %g, %g and %g',
                $baselineMean,
                $standardDeviation,
                $minimalLift,
            ));
        }

        $variance = $standardDeviation * $standardDeviation;

        return self::sized(
            control: $control,
            weights: $weights,
            decidingMetrics: $decidingMetrics,
            errorLevel: $errorLevel,
            lowerIsBetter: $lowerIsBetter,
            power: $power,
            controlVariance: $variance,
            // larger amounts spread proportionally wider
            variantVariance: $variance * (1.0 + $minimalLift) ** 2.0,
            difference: $baselineMean * $minimalLift,
            eventsPerParticipant: $baselineMean * $baselineMean / ($baselineMean * $baselineMean + $variance),
        );
    }

    /**
     * Error level of one comparison: the declared one split over the variants and the deciding metrics.
     */
    public function comparisonErrorLevel(): float
    {
        return $this->errorLevel / (float) ((\count($this->weights) - 1) * \count($this->decidingMetrics));
    }

    /**
     * @return list<string> every variant except the control
     */
    public function comparedVariants(): array
    {
        return array_values(array_filter(
            array_map(strval(...), array_keys($this->weights)),
            fn(string $variant): bool => $variant !== $this->control,
        ));
    }

    /**
     * Share of the participants the variant is expected to get.
     */
    public function share(string $variant): float
    {
        return (float) $this->weights[$variant] / (float) array_sum($this->weights);
    }

    /**
     * @return array<array-key, int> variant name => participants, rounded up
     */
    public function participantsPerVariant(): array
    {
        $weightSum = (float) array_sum($this->weights);

        return array_map(
            fn(int|float $weight): int => (int) ceil((float) $this->plannedParticipants * (float) $weight / $weightSum),
            $this->weights,
        );
    }

    /**
     * @param array<array-key, int|float> $weights
     * @param list<string> $decidingMetrics
     * @param list<string> $lowerIsBetter
     */
    private static function sized(
        string $control,
        array $weights,
        array $decidingMetrics,
        float $errorLevel,
        array $lowerIsBetter,
        float $power,
        float $controlVariance,
        float $variantVariance,
        float $difference,
        float $eventsPerParticipant,
    ): self {
        if (!($power >= 0.5 && $power < 1.0)) {
            throw new \InvalidArgumentException(sprintf('Power must be at least 0.5 and below 1, got %g', $power));
        }

        // validates the arguments the size is computed from
        $draft = new self(
            control: $control,
            weights: $weights,
            plannedParticipants: 1,
            decidingMetrics: $decidingMetrics,
            errorLevel: $errorLevel,
            lowerIsBetter: $lowerIsBetter,
        );

        // the size of a rise is not the size of an equal fall, so a sign no deciding metric improves in is a mistake
        if ($difference > 0.0 ? \count($lowerIsBetter) === \count($decidingMetrics) : $lowerIsBetter === []) {
            throw new \InvalidArgumentException('Minimal lift must be positive, or negative for a metric where lower is better');
        }

        $sampleSize = new SampleSize(errorLevel: $draft->comparisonErrorLevel(), power: $power);
        $total = 0.0;

        foreach ($draft->comparedVariants() as $variant) {
            $total = max($total, $sampleSize->total(
                controlShare: $draft->share($control),
                variantShare: $draft->share($variant),
                controlVariance: $controlVariance,
                variantVariance: $variantVariance,
                difference: $difference,
                eventsPerParticipant: $eventsPerParticipant,
            ));
        }

        if ($total > 1e15) {
            throw new \InvalidArgumentException('Minimal lift is too small to be found by any realistic test');
        }

        return new self(
            control: $control,
            weights: $weights,
            plannedParticipants: (int) ceil($total),
            decidingMetrics: $decidingMetrics,
            errorLevel: $errorLevel,
            lowerIsBetter: $lowerIsBetter,
        );
    }
}
