<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

use Rasuvaeff\AbTesting\Stats\Math\LogGamma;

/**
 * Do the participants split between the variants as the weights say?
 *
 * The p-value stays valid however often it is looked at, unlike that of a chi-squared test: Lindon and
 * Malek, "Anytime-Valid Inference for Multinomial Count Data", arXiv:2011.03567v2, eq. (3) and Theorem 2.2,
 * with a Dirichlet prior centred at the expected split. The odds of several priors, narrow to wide, are
 * averaged with fixed shares: each of them is a test martingale, so their average is one too, and the
 * bound on false alarms holds as for a single prior (docs/method.md).
 *
 * @api
 */
final readonly class SampleRatioCheck
{
    /**
     * Chance of one check to raise a false alarm at any look during the whole test. TestAnalysis runs two,
     * on the assigned and on the measured participants.
     */
    public const float ERROR_LEVEL = 0.01;

    /**
     * Weight of a prior in participants => its share of the mixture. The wide priors see a variant that lost
     * a large part of its participants within a few hundred of them; 1000 is the fastest or close to it for
     * tests of 10 000 to 1 000 000 participants and keeps most of the weight; 10 000 serves the largest
     * tests. Fixed before any data is seen: priors chosen by the data would void the bound.
     */
    private const array PRIORS = [10 => 0.1, 100 => 0.1, 1_000 => 0.7, 10_000 => 0.1];

    private function __construct(
        public bool $passed,
        public float $pValue,
    ) {}

    /**
     * @internal TestAnalysis runs it at every look
     *
     * @param array<array-key, int> $participants variant name => participants, every variant of the plan
     */
    public static function of(TestPlan $plan, array $participants): self
    {
        $odds = 0.0;

        foreach (self::PRIORS as $concentration => $share) {
            $odds += $share * exp(self::logOdds($plan, $participants, $concentration));
        }

        // odds above any float are INF and give 0.0, odds below one are no evidence at all
        $pValue = 1.0 / max(1.0, $odds);

        return new self(passed: $pValue > self::ERROR_LEVEL, pValue: $pValue);
    }

    /**
     * Logarithm of the odds against the planned split under one prior, eq. (3).
     *
     * @param array<array-key, int> $participants
     */
    private static function logOdds(TestPlan $plan, array $participants, float $concentration): float
    {
        $total = (float) array_sum($participants);
        $logOdds = LogGamma::of($concentration) - LogGamma::of($concentration + $total);

        foreach ($participants as $variant => $count) {
            $share = $plan->share((string) $variant);
            $prior = $concentration * $share;
            $logOdds += LogGamma::of($prior + (float) $count) - LogGamma::of($prior) - (float) $count * log($share);
        }

        return $logOdds;
    }
}
