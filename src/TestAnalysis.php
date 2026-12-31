<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

use Rasuvaeff\AbTesting\Stats\Math\Moments;
use Rasuvaeff\AbTesting\Stats\Math\PairInterval;

/**
 * One look at a running or finished test.
 *
 * @api
 */
final readonly class TestAnalysis
{
    /**
     * Effective events the smaller variant of a pair must be expected to hold. Nothing is decided below
     * it, docs/method.md has the measurements.
     */
    public const float MINIMUM_EVENTS = 30.0;

    private SampleRatioCheck $assignedRatio;

    /**
     * @param array<array-key, int> $assigned variant name => participants assigned so far, those with an open window included
     */
    public function __construct(
        private TestPlan $plan,
        private array $assigned,
    ) {
        $this->assertEveryVariant($assigned);

        foreach ($assigned as $variant => $participants) {
            if ($participants < 0) {
                throw new \InvalidArgumentException(sprintf('Assigned participants of variant "%s" must not be negative', $variant));
            }
        }

        $this->assignedRatio = SampleRatioCheck::of($plan, $assigned);
    }

    /**
     * @param list<ConversionData> $variants every variant of the plan once
     */
    public function conversion(string $metric, array $variants): Report
    {
        $moments = [];

        foreach ($variants as $data) {
            $this->assertNew($moments, $data->variant, $data->participants);
            $moments[$data->variant] = Moments::rate(participants: $data->participants, converted: $data->converted);
        }

        $this->assertEveryVariant($moments);
        $sampleRatio = $this->sampleRatio($moments);

        return new Report(
            metric: $metric,
            sampleRatio: $sampleRatio,
            comparisons: $this->comparisons($metric, $moments, $sampleRatio, []),
            plannedSizeReached: $this->plannedSizeReached($moments),
            problems: [],
            revenue: [],
        );
    }

    /**
     * @param list<RevenueData> $variants every variant of the plan once
     * @param list<DataProblem> $problems what the source of the numbers found, an empty list when it looked and found
     *                                    nothing; refunds above the gross revenue of a variant are found here. A sum
     *                                    that does not wait for refunds is DataProblem::PreliminaryAmounts
     */
    public function revenue(string $metric, array $variants, array $problems): Report
    {
        $moments = [];

        foreach ($variants as $data) {
            $this->assertNew($moments, $data->variant, $data->participants);
            $moments[$data->variant] = Moments::mean(participants: $data->participants, sum: $data->net, squares: $data->netSquares);

            if ($data->refunds > $data->gross && !\in_array(DataProblem::RefundsAboveOrders, $problems, strict: true)) {
                $problems[] = DataProblem::RefundsAboveOrders;
            }
        }

        $this->assertEveryVariant($moments);
        $sampleRatio = $this->sampleRatio($moments);
        $comparisons = $this->comparisons($metric, $moments, $sampleRatio, $problems);

        return new Report(
            metric: $metric,
            sampleRatio: $sampleRatio,
            comparisons: $comparisons,
            plannedSizeReached: $this->plannedSizeReached($moments),
            problems: $problems,
            revenue: $this->summaries($variants, $comparisons),
        );
    }

    /**
     * @param array<array-key, Moments> $moments
     * @param list<DataProblem> $problems
     *
     * @return array<array-key, Comparison>
     */
    private function comparisons(string $metric, array $moments, SampleRatioCheck $sampleRatio, array $problems): array
    {
        $comparisons = [];

        foreach ($this->plan->comparedVariants() as $variant) {
            $comparisons[$variant] = $this->compare(
                metric: $metric,
                variant: $variant,
                control: $moments[$this->plan->control],
                moments: $moments[$variant],
                ratioPassed: $sampleRatio->passed,
                amountsSound: $problems === [],
            );
        }

        return $comparisons;
    }

    private function compare(
        string $metric,
        string $variant,
        Moments $control,
        Moments $moments,
        bool $ratioPassed,
        bool $amountsSound,
    ): Comparison {
        $events = $control->sharedEvents($moments);
        $obstacle = match (true) {
            !$amountsSound => NoDecisionReason::DataProblem,
            $events < self::MINIMUM_EVENTS => NoDecisionReason::NotEnoughData,
            default => null,
        };

        if (!$ratioPassed || $obstacle instanceof NoDecisionReason) {
            return new Comparison(
                variant: $variant,
                outcome: $ratioPassed ? Outcome::NoDecisionYet : Outcome::SampleRatioMismatch,
                reason: $ratioPassed ? $obstacle : null,
                controlValue: $control->value(),
                variantValue: $moments->value(),
                difference: null,
                lift: null,
                effectiveEvents: $events,
            );
        }

        $difference = PairInterval::between(plan: $this->plan, variant: $variant, control: $control, moments: $moments);
        $reason = match (true) {
            !\in_array($metric, $this->plan->decidingMetrics, strict: true) => NoDecisionReason::MetricDoesNotDecide,
            $difference->lower <= 0.0 && $difference->upper >= 0.0 => NoDecisionReason::IntervalCoversZero,
            default => null,
        };
        $controlValue = $control->value();
        $lowerIsBetter = \in_array($metric, $this->plan->lowerIsBetter, strict: true);

        return new Comparison(
            variant: $variant,
            outcome: match (true) {
                $reason instanceof NoDecisionReason => Outcome::NoDecisionYet,
                // decided, so the whole interval is on one side of zero
                $difference->lower > 0.0 !== $lowerIsBetter => Outcome::BetterThanControl,
                default => Outcome::WorseThanControl,
            },
            reason: $reason,
            controlValue: $controlValue,
            variantValue: $moments->value(),
            difference: $difference,
            lift: $controlValue !== null && $controlValue > 0.0 ? $difference->estimate / $controlValue : null,
            effectiveEvents: $events,
        );
    }

    /**
     * @param list<RevenueData> $variants
     * @param array<array-key, Comparison> $comparisons
     *
     * @return array<array-key, RevenueSummary>
     */
    private function summaries(array $variants, array $comparisons): array
    {
        $moments = [];

        foreach ($variants as $data) {
            $moments[$data->variant] = Moments::ratio(
                participants: $data->participants,
                sum: $data->net,
                squares: $data->netSquares,
                denominator: $data->orders,
                denominatorSquares: $data->orderSquares,
                products: $data->netOrderProducts,
            );
        }

        $control = $moments[$this->plan->control];
        $summaries = [];

        foreach ($variants as $data) {
            // the net revenue interval is already withheld when the split, the amounts or the volume are wrong
            $comparable = ($comparisons[$data->variant] ?? null)?->difference instanceof Interval
                && min($control->denominatorEvents(), $moments[$data->variant]->denominatorEvents()) >= self::MINIMUM_EVENTS;

            $summaries[$data->variant] = new RevenueSummary(
                gross: $data->gross,
                refunds: $data->refunds,
                net: $data->net,
                orders: $data->orders,
                refundRate: $data->gross > 0 ? $data->refunds / $data->gross : null,
                averageOrderValue: $moments[$data->variant]->value(),
                averageOrderValueDifference: $comparable
                    ? PairInterval::between(plan: $this->plan, variant: $data->variant, control: $control, moments: $moments[$data->variant])
                    : null,
            );
        }

        return $summaries;
    }

    /**
     * Both the assigned participants and the ones the metric is computed from must split as planned:
     * a loss between the two is a mismatch as well.
     *
     * @param array<array-key, Moments> $moments
     */
    private function sampleRatio(array $moments): SampleRatioCheck
    {
        $measuredRatio = SampleRatioCheck::of($this->plan, array_map(static fn(Moments $variant): int => $variant->participants, $moments));

        return $measuredRatio->pValue < $this->assignedRatio->pValue ? $measuredRatio : $this->assignedRatio;
    }

    /**
     * @param array<array-key, Moments> $moments
     */
    private function plannedSizeReached(array $moments): bool
    {
        return array_sum(array_map(static fn(Moments $variant): int => $variant->participants, $moments))
            >= $this->plan->plannedParticipants;
    }

    /**
     * @param array<array-key, Moments> $given
     */
    private function assertNew(array $given, string $variant, int $participants): void
    {
        if (isset($given[$variant])) {
            throw new \InvalidArgumentException(sprintf('Variant "%s" is given twice', $variant));
        }

        if (isset($this->assigned[$variant]) && $participants > $this->assigned[$variant]) {
            throw new \InvalidArgumentException(sprintf('Variant "%s" has more participants than were assigned to it', $variant));
        }
    }

    /**
     * @param array<array-key, mixed> $variants variant name => anything
     */
    private function assertEveryVariant(array $variants): void
    {
        $unknown = array_diff_key($variants, $this->plan->weights);
        $missing = array_diff_key($this->plan->weights, $variants);

        if ($unknown !== [] || $missing !== []) {
            throw new \InvalidArgumentException(sprintf(
                'Every variant of the plan is needed, one without participants too; missing: [%s], not in the plan: [%s]',
                implode(', ', array_keys($missing)),
                implode(', ', array_keys($unknown)),
            ));
        }
    }
}
