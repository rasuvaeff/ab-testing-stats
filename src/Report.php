<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

/**
 * Result of one metric at one look. Earlier looks are not remembered: a decision counts from the first look
 * that gives it, so the caller has to store it and stop.
 *
 * @api
 */
final readonly class Report
{
    /**
     * @param array<array-key, Comparison> $comparisons variant name => comparison, the control excluded
     * @param bool $plannedSizeReached the test is over: waiting longer was not part of the plan
     * @param list<DataProblem> $problems
     * @param array<array-key, RevenueSummary> $revenue variant name => summary, the control included; empty for a conversion metric
     */
    public function __construct(
        public string $metric,
        public SampleRatioCheck $sampleRatio,
        public array $comparisons,
        public bool $plannedSizeReached,
        public array $problems,
        public array $revenue,
    ) {}

    /**
     * Variants better than the control. With several of them the data does not say which one is the best.
     *
     * @return list<string>
     */
    public function betterThanControl(): array
    {
        $variants = [];

        foreach ($this->comparisons as $comparison) {
            if ($comparison->outcome === Outcome::BetterThanControl) {
                $variants[] = $comparison->variant;
            }
        }

        return $variants;
    }
}
