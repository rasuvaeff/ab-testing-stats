# rasuvaeff/ab-testing-stats

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/ab-testing-stats/v)](https://packagist.org/packages/rasuvaeff/ab-testing-stats)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/ab-testing-stats/downloads)](https://packagist.org/packages/rasuvaeff/ab-testing-stats)
[![Build](https://github.com/rasuvaeff/ab-testing-stats/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing-stats/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/ab-testing-stats/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing-stats/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/ab-testing-stats/actions/workflows/static-analysis.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/ab-testing-stats/php)](https://packagist.org/packages/rasuvaeff/ab-testing-stats)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)

[Русская версия](README.ru.md)

The verdict of an A/B test, computed from aggregated numbers. You may look at the result every day and stop as
soon as there is a decision: the declared error level covers all the looks together. It works with conversions
and with net revenue per participant, checks that participants were split as planned, and says "no decision"
when the data does not support one.

The package has no dependencies. It does not assign variants, store events or query a database.

> Using an AI coding assistant? [llms.txt](llms.txt) contains a compact API reference you can share with the model.
> Projects using the [llm/skills](https://github.com/roxblnfk/skills) Composer plugin also get this package's agent skill synced into `.agents/skills/` automatically on install.

## Requirements

- PHP 8.3+

## Installation

```bash
composer require rasuvaeff/ab-testing-stats
```

## Usage

### 1. Plan the test before it starts

```php
use Rasuvaeff\AbTesting\Stats\TestPlan;

$plan = TestPlan::forConversion(
    control: 'control',
    weights: ['control' => 1, 'green' => 1],
    decidingMetrics: ['purchase'],
    baselineRate: 0.03,   // the control converts 3% now
    minimalLift: 0.10,    // 3.0% -> 3.3% is the smallest change worth finding
);

$plan->plannedParticipants;      // for the whole test
$plan->participantsPerVariant(); // ['control' => ..., 'green' => ...]
```

`TestPlan::forRevenue()` does the same for net revenue per participant. It needs the mean and the standard
deviation over **all** participants, those who bought nothing included. Each of them sizes the test for its own
metric: with several deciding metrics compute every size and store the largest.

Store the constructor arguments with the test and build the same plan at every look:

```php
$plan = new TestPlan(
    control: 'control',
    weights: ['control' => 1, 'green' => 1],
    plannedParticipants: 203_766,
    decidingMetrics: ['purchase'],
    errorLevel: 0.05,
);
```

#### When lower is better

Errors, unsubscribes, returns: name such metrics in `lowerIsBetter`, and give the change to find a minus:

```php
$plan = TestPlan::forConversion(
    control: 'control',
    weights: ['control' => 1, 'green' => 1],
    decidingMetrics: ['purchase', 'checkout_error'],
    baselineRate: 0.03,             // 3% of the participants meet an error now
    minimalLift: -0.10,             // 3.0% -> 2.7%
    lowerIsBetter: ['checkout_error'],
);
```

Only the word of the outcome turns over: fewer errors is `BetterThanControl`. `difference` and `lift` stay the
variant minus the control, so a better variant has them negative.

Changing the plan after looking at the results voids the error level.

### 2. Look at a conversion

```php
use Rasuvaeff\AbTesting\Stats\ConversionData;
use Rasuvaeff\AbTesting\Stats\TestAnalysis;

$analysis = new TestAnalysis(
    plan: $plan,
    assigned: ['control' => 70_210, 'green' => 69_950], // everybody assigned so far
);

$report = $analysis->conversion(metric: 'purchase', variants: [
    new ConversionData(variant: 'control', participants: 68_000, converted: 2_040),
    new ConversionData(variant: 'green', participants: 67_800, converted: 2_420),
]);

$green = $report->comparisons['green'];
$green->outcome;            // Outcome::BetterThanControl
$green->difference->lower;  // the interval of the absolute difference, green minus control
$green->difference->upper;
$green->lift;               // relative difference, for display; null when the control is at zero
```

`participants` are only those whose attribution window has **closed**. With a window of 14 days, somebody who
entered yesterday belongs to `assigned`, but not yet to `participants`.

### 3. Read the outcome

| `Outcome` | Meaning |
|---|---|
| `BetterThanControl` | the interval lies above zero, or below it for a metric of `lowerIsBetter` |
| `WorseThanControl` | the other side |
| `NoDecisionYet` | see `reason` |
| `SampleRatioMismatch` | participants are not split as the weights say; find the bug, the numbers mean nothing until then |

| `NoDecisionReason` | Meaning |
|---|---|
| `NotEnoughData` | too few events, no interval is given |
| `IntervalCoversZero` | keep collecting. At the planned end: the effect was not found, which is **not** a proof of equality |
| `DataProblem` | the amounts cannot be trusted or are not final, `$report->problems` says why |
| `MetricDoesNotDecide` | the metric is not in `decidingMetrics`; its interval is shown for information |

The first look with a decision ends the test: store that report and stop. The package remembers nothing between
looks, and a later look at the same test may again say `NoDecisionYet`.

`$report->plannedSizeReached` tells when the test is over without a decision. `$report->betterThanControl()` lists the variants that beat
the control. With several of them the package does **not** say which one is the best: variants are only compared
with the control.

### 4. Look at net revenue

```php
use Rasuvaeff\AbTesting\Stats\RevenueData;

$report = $analysis->revenue(metric: 'net_revenue', variants: [
    new RevenueData(
        variant: 'control',
        participants: 68_000,
        gross: 10_938_000,              // minor units, cents
        refunds: 541_000,
        net: 10_397_000,                // gross - refunds, each participant cut at the cap
        netSquares: 1.02e11,            // SUM(net * net) over participants
        orders: 2_150,                  // orders that were not refunded in full
        orderSquares: 2_260.0,          // SUM(orders * orders) over participants
        netOrderProducts: 10_730_000.0, // SUM(net * orders) over participants
    ),
    // ... every other variant of the plan
], problems: []);
```

Squares and products are taken **per participant** and then added up. Group by participant first:

```sql
SELECT variant,
       COUNT(*)                               AS participants,
       SUM(gross)                             AS gross,
       SUM(refunds)                           AS refunds,
       SUM(net)                               AS net,
       SUM(CAST(net AS DOUBLE PRECISION) * net)       AS net_squares,
       SUM(orders)                            AS orders,
       SUM(CAST(orders AS DOUBLE PRECISION) * orders) AS order_squares,
       SUM(CAST(net AS DOUBLE PRECISION) * orders)    AS net_order_products
FROM per_participant -- one row per participant, zeros for those who bought nothing
GROUP BY variant
```

`problems` is required on purpose. Pass what your query found, any of them leaves the revenue without a verdict:
`DataProblem::MixedCurrencies`, `MissingAmounts`, `RefundsAboveOrders`, and `PreliminaryAmounts` for a sum that
does not wait for refunds. The package itself only sees refunds above the gross revenue of a whole variant.
`$report->problems` gives them back for display.

Only net revenue per participant can decide. `$report->revenue['green']` explains it and has no outcome:
`gross`, `refunds`, `refundRate`, `net`, `orders`, `averageOrderValue` and `averageOrderValueDifference` with its
interval.

## How it works and what it promises

| Part | Method |
|---|---|
| Interval valid at every look | asymptotic confidence sequence: Waudby-Smith, Arbour, Sinha, Kennedy, Ramdas, [arXiv:2103.06476v9](https://arxiv.org/abs/2103.06476v9), eq. (8), tuned for the planned size by eq. (49) |
| Average order value | same paper, Proposition 3.5 (delta method) |
| Sample ratio check | Lindon, Malek, [arXiv:2011.03567v2](https://arxiv.org/abs/2011.03567v2), eq. (3), over four priors from narrow to wide; each of the two checks, on assigned and on measured participants, raises a false alarm at any look in at most 1% of tests |
| Several variants and metrics | the error level is divided by (variants − 1) × deciding metrics |
| At least 30 effective events in the smaller group | own rule, chosen by simulation |
| The larger of two variance estimates | own addition, can only widen the interval |

- **The error level is measured, not proven.** The theory is for large samples. In simulations of identical
  variants with 28 to 300 looks, also up to three times the plan, a declared 5% gave at most 2.3% false decisions.
- **Peeking has a price.** A planned test is 1.9 times larger than one that is looked at once, at its end. With the
  planned effect half of the tests end at about 60% of the plan.
- **Cap the revenue per participant.** Cut the net amount of a participant at a value fixed before the start, for
  example the 99th percentile of past buyers. Without a cap the level is not guaranteed when the variants have the same
  mean revenue but one of them has rarer and much larger orders: at 50/50 it was called worse in up to about 4% of
  tests with a look a day until the planned end, and in up to 7% with 300 looks or past the plan. At 90/10 it was up to
  12%. With a cap it stayed below 3% in every case measured, and the verdict is then about the cut revenue.
- **Stop at the planned size.** Conversion tests kept the level even at three times the plan, uncapped revenue did not.
- **Participants must be independent.** One person counted as several participants makes the intervals too narrow.
- **A split that passed is not a proof.** At 50/50 a variant that lost half of its participants is seen from about
  150 participants of the test, one that lost a tenth from about 5000, one that lost 1% from about 600 000.

All measurements: [docs/method.md](docs/method.md). Why no existing library was used:
[docs/prior-art.md](docs/prior-art.md).

## Public API

| Class | Description |
|---|---|
| `TestPlan` | Weights, planned size, deciding metrics and error level; `forConversion()` and `forRevenue()` compute the size |
| `TestAnalysis` | One look: `conversion()` and `revenue()` return a `Report` |
| `ConversionData` | Participants and converted participants of one variant |
| `RevenueData` | Sums over participants of one variant |
| `DataProblem` | What the source found wrong with the amounts |
| `Report` | Result of one metric: `sampleRatio`, `comparisons`, `plannedSizeReached`, `problems`, `revenue`, `betterThanControl()` |
| `Comparison` | One variant against the control: `outcome`, `reason`, values, `difference`, `lift`, `effectiveEvents` |
| `Outcome` | Four outcomes |
| `NoDecisionReason` | Why there is no decision |
| `Interval` | `estimate`, `lower`, `upper` |
| `SampleRatioCheck` | `passed` and `pValue` of the split |
| `RevenueSummary` | Gross, refunds, net and average order value of one variant |

`Report` can be passed to `json_encode()` as it is.

## Security

The package does no input or output. Invalid numbers throw `InvalidArgumentException`: more conversions than
participants, sums of squares that are impossible for their sums, a missing, unknown or repeated variant.
Exception messages contain variant names, escape them when you show them in HTML.

## Examples

See [examples/](examples/) for runnable scripts.

| Script | Shows | Needs server? |
|---|---|---|
| `verdict.php` | Planning, three looks at a running test, a broken split, net revenue with its explanation | no |

## Development

No PHP/Composer on the host, run in Docker via the `composer:2` image:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer install
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Or with Make:

```bash
make install
make build
make cs-fix
make test
make test-coverage
make mutation
make release-check
```

`make test-coverage` and `make mutation` bootstrap `pcov` inside the
`composer:2` container because the base image has no coverage driver.

## License

[BSD-3-Clause](LICENSE.md)
