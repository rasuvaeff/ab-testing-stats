# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.2.0 — 2026-12-31

- `TestPlan`: `lowerIsBetter` names the deciding metrics where a smaller value is the improvement, such as errors or
  unsubscribes. `BetterThanControl` and `WorseThanControl` follow it; `difference` and `lift` stay the variant minus
  the control. Plans stored without it mean the same as before.
- `TestPlan::forConversion()` takes a negative `minimalLift` for such a metric: 3% → 2.7% needs fewer participants than
  3% → 3.3%.

## 0.1.0 — 2026-12-30

- `TestPlan`: weights, planned size, deciding metrics and error level; `forConversion()` and `forRevenue()` compute
  the size for the same rule the analysis uses.
- `TestAnalysis`: a verdict for a conversion or for net revenue per participant that may be looked at at any time.
  Four outcomes, a reason whenever there is no decision.
- Sample ratio check that keeps its level under repeated looks, on assigned and on measured participants. It mixes
  four priors, so that a variant that lost half of its participants is seen in a test of a few hundred.
- `DataProblem::PreliminaryAmounts` for a sum that does not wait for refunds: no verdict on it.
- Average order value with an interval, refund rate and gross revenue as an explanation of net revenue.
- `docs/method.md`: sources, formulas and measured error rates; `tools/simulate.py` reproduces them.
