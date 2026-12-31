---
name: rasuvaeff-ab-testing-stats
description: >-
  Compute and read the verdict of an A/B test with rasuvaeff/ab-testing-stats: TestPlan, TestAnalysis,
  ConversionData, RevenueData, Report, Comparison, Outcome, NoDecisionReason, SampleRatioCheck. Use when writing,
  reviewing or debugging code that sizes a test, aggregates conversions or net revenue per variant, looks at a
  running test, or shows its result in a project that has this package installed.
---

# rasuvaeff/ab-testing-stats

Verdict of an A/B test from aggregated numbers, valid at every look. Namespace `Rasuvaeff\AbTesting\Stats`.
The API with examples is in `llms.txt` of the package.

## Check on every change

1. **The plan is fixed before the start and stored.** `plannedParticipants`, `weights`, `decidingMetrics` and
   `errorLevel` must come from storage, not from the current data or the current configuration. A plan rebuilt from
   changed weights gives a false sample ratio mismatch.
2. **`participants` are closed windows only.** Filter by `assigned_at <= now - window`, for revenue also by the refund
   window. Everybody assigned goes to `assigned`.
3. **One person is one participant.** Counting sessions or devices makes the intervals too narrow.
4. **Squares are per participant.** `SUM(amount * amount)` over orders is wrong when somebody has two orders: group by
   participant first, include those with zero.
5. **`problems` is filled by a real check.** `[]` without looking for mixed currencies, missing amounts and refunds
   above the order hides a broken verdict. A sum taken before refunds could come is `DataProblem::PreliminaryAmounts`.
6. **Every metric that may name a winner is in `decidingMetrics`.** Adding one after the start is changing the plan.
7. **A metric where lower is better is in `lowerIsBetter`.** Without it fewer errors are `WorseThanControl`. It belongs to
   the stored plan like the rest. `difference` and `lift` are not turned over: do not negate them for display.
8. **The first decision is stored and ends the test.** The package remembers nothing: recomputing a finished test
   later may turn `BetterThanControl` into `NoDecisionYet`.
9. **Revenue is capped per participant**, before squaring, at a value fixed before the start. Without a cap the error
   level may be exceeded when one variant has rarer and larger orders (`docs/method.md`, "Known limit").

## Reading the result

| Seen | Say | Do not say |
|---|---|---|
| `BetterThanControl` | better than the control | the best variant |
| `NoDecisionYet` + `IntervalCoversZero`, planned size reached | the effect was not found | the variants are equal |
| `NoDecisionYet` + `NotEnoughData` | too early | no difference |
| `NoDecisionYet` + `DataProblem` | the amounts cannot be judged yet, and why: `$report->problems` | a winner by the sums |
| `SampleRatioMismatch` | the split is broken, look for lost participants | anything about the metric |

Show `difference` with both ends of the interval. `lift` is for display only, has no interval, and is null when the
control value is zero: print nothing then, not `+0%`.

A split that passed is not a proof: a loss of a tenth of a variant is seen from about 5000 participants at 50/50,
a loss of a half from about 150.

## Choosing the size

- `TestPlan::forConversion()` / `forRevenue()`. The size is 1.9 times a fixed-horizon calculator's answer: that is the
  price of looking every day. It is computed for one metric: with several deciding ones store the largest size.
- For revenue use equal weights and a cap per participant. The mean and the deviation given to `forRevenue()` are those of
  the capped amounts.
