<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

use Rasuvaeff\AbTesting\Stats\Math\LogGamma;

/**
 * Do the participants split between the variants as the weights say?
 *
 * The p-value stays valid however often it is looked at, unlike that of a chi-squared test: Lindon and
 * Malek, "Anytime-Valid Inference for Multinomial Count Data", arXiv:2011.03567v2, eq. (3) and Theorem 2.2,
 * with a Dirichlet prior centred at the expected split.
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
     * Weight of the prior in participants. 1000 is the fastest or close to it for tests of 10 000 to
     * 1 000 000 participants (docs/method.md).
     */
    private const float CONCENTRATION = 1_000.0;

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
        $total = (float) array_sum($participants);
        $logOdds = LogGamma::of(self::CONCENTRATION) - LogGamma::of(self::CONCENTRATION + $total);

        foreach ($participants as $variant => $count) {
            $share = $plan->share((string) $variant);
            $prior = self::CONCENTRATION * $share;
            $logOdds += LogGamma::of($prior + (float) $count) - LogGamma::of($prior) - (float) $count * log($share);
        }

        $pValue = min(1.0, exp(-$logOdds));

        return new self(passed: $pValue > self::ERROR_LEVEL, pValue: $pValue);
    }
}
