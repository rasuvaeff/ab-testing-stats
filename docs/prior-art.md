# Prior art: is there already a PHP library for this?

Studied on 2026-12-29. Sources were downloaded and read; the calculations were run in a container
against SciPy 1.18 on five 2x2 tables. Packagist and GitHub were searched for "ab test", "split test",
"ab testing statistics", "experiment statistics", "sequential test", "significance test" and
"sample ratio mismatch".

**Verdict: own package.** No library covers the list. The two things that decide it — a rule that stays
valid when the result is looked at every day, and revenue from aggregates — are missing from every
library that can be installed on its own under an open licence.

## What was compared

| Library | Licence | Last release | PHP | Where |
|---|---|---|---|---|
| `andreekeberg/abby` | MIT | 1.1.1, 2020-05-20 | >=5.4 | Packagist |
| `jecis-repos/ab-stats` (composer name `jekabs/ab-stats`) | MIT | no tag, last commit 2026-09-29 | ^8.1 | GitHub only, not on Packagist |
| `bentools/split-test-analyzer` | MIT | 1.1, 2017-12-01 | >=7.1 | Packagist |
| `amjadiqbal/laravel-pennant-experiments` | MIT | 0.1.2, 2026-10-24 | ^8.3 | Packagist, Laravel only |
| `caturseptian/laravel-pennant-analytics` | MIT | 1.0.0, 2026-10-13 | ^8.2 | Packagist, Laravel only |
| `lapis/ab-test` | MIT | 1.1.1, 2026-12-23 | ^8.5 | Packagist, Lapis CMS only |
| `livehand/abtestcraft` | Craft licence (paid, one site) | 1.11.1, 2026-12-27 | >=8.2 | Packagist, Craft CMS only |
| `innocraft/php-experiments` | LGPL-3.0 | 1.0.5, 2025-12-29 | >=5.5.9 | Packagist; assigns variants, no statistics |
| `cleatsquad/php-bandit` | MIT | 1.0.2, 2026-08-14 | >=8.2 | Packagist; a bandit, not a verdict |

## Coverage of the 0.1.0 list

| | abby | ab-stats | split-test-analyzer | pennant-experiments | pennant-analytics | abtestcraft |
|---|---|---|---|---|---|---|
| Difference with an interval | no | no | no | yes | no | yes |
| Correction for several variants | no | Bonferroni | no | Bonferroni | Bonferroni | Holm |
| Sample ratio check | no | no | no | no | no | chi-squared at 0.001 |
| Separate outcomes with a reason | no | text only | no | partly | partly | yes |
| Planning | yes, own formula | yes, fixed horizon | no | yes, fixed horizon | no | yes, fixed horizon |
| Tolerates peeking | no | no | no | no, says so in the README | no | only the safety guardrail; winners use two hand-picked levels |
| Revenue, unequal variances | no | no | no | no | no | yes, from rows, not aggregates |
| Average order value (ratio) | no | no | no | no | no | yes, from rows |

`abtestcraft` is the closest. It is a Craft CMS plugin under a paid per-site licence, its statistics are an
internal helper, and it needs a row per buyer. It cannot be a dependency.

## Accuracy against SciPy

Converted/participants: A 120/1000 vs 150/1000, B 200/10000 vs 260/10000, C 50/5000 vs 100/5000,
D 10/200 vs 12/200, E 1500/50000 vs 1650/50000.

| Library | Quantity | Result |
|---|---|---|
| abby | normal CDF of the unpooled z | matches to 1e-15 |
| abby | meaning of "confidence 0.95" | one-sided for whichever variant leads, so two identical variants pass it in 10% of tests, not 5% |
| ab-stats | Yates chi-squared p-value | Wilson-Hilferty approximation: A 0.0546 vs 0.0577, C 9.8e-5 vs 5.5e-5 (77% off in the tail) |
| ab-stats | fixed-horizon sample size | matches |
| split-test-analyzer | probability to be best | Monte Carlo rounded to whole percent: 98, 100, 100, 67, 100 vs 97.5, 99.77, 99.998, 66.6, 99.67; not reproducible, no seed |
| pennant-experiments | pooled z-test, Wald interval, Fleiss sample size, Beta probability | matches to 1e-9 or better |

`pennant-experiments` is accurate, but it answers a different question: its README states that its p-value
holds only at the planned size and must not be checked every day.
