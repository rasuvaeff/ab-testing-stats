# Method and measurements

What the package computes, where it comes from, and how often it is wrong when measured.
Everything below was measured on 2026-12-29 with `tools/simulate.py` (NumPy), the sample ratio check again on
2026-12-30. `tests/ReplayTest.php` replays 120 simulated tests look by look and checks that the PHP code gives the
same decisions and the same intervals.

## Sources

| Part | Source | Status |
|---|---|---|
| Boundary valid at every look | Waudby-Smith, Arbour, Sinha, Kennedy, Ramdas, "Time-uniform central limit theory and asymptotic confidence sequences", [arXiv:2103.06476v9](https://arxiv.org/abs/2103.06476v9), Theorem 2.2, eq. (8) | as published |
| Tuning of the boundary | same paper, Appendix B.2, eq. (49), exact form | as published, for the planned size |
| Difference of two groups in a randomised test | same paper, Theorem 3.1 and Corollary 3.4 | as published |
| Ratio (average order value) | same paper, Proposition 3.5 (delta method) | as published |
| Larger of two variances | **not from the paper**, see "Unequal groups" | own addition, can only widen the interval |
| Minimum of 30 effective events | **not from the paper**, see "Minimum" | own rule, chosen by simulation |
| Sample ratio check | Lindon, Malek, "Anytime-Valid Inference for Multinomial Count Data", [arXiv:2011.03567v2](https://arxiv.org/abs/2011.03567v2), eq. (3) and Theorem 2.2 | as published for one prior; the four priors and their shares are an own choice, see "Sample ratio check" |
| Several variants and metrics | Bonferroni | textbook |

## The interval

For the control `0` and a variant `k` with `n` participants, a value `m` and a variance per participant `v`:

```
t  = n0 + nk                              participants of the pair so far
t* = planned participants × (share0 + sharek)
a  = error level / ((variants − 1) × deciding metrics)
y  : root above 1 of  y − ln(y) = 1 − 2 ln(a)          eq. (49)
x  = (y − 1) × t / t*
c  = sqrt( 2 (x + 1) / x × ln( sqrt(x + 1) / a ) )     eq. (8), in standard errors
V  = max( v0/n0 + vk/nk ,  v0/nk + vk/n0 )

interval = (mk − m0) ± c × sqrt(V)
```

The same formula serves all three metrics, only `m` and `v` differ:

| Metric | m | v |
|---|---|---|
| conversion | converted / n | sample variance of zeros and ones |
| net revenue per participant | net / n | (Σy² − (Σy)²/n) / (n − 1) |
| average order value | net / orders | Σ(y − m·x)² / (n − 1) × (n / orders)², x = orders of a participant |

The tuning uses the planned size, never the data. The boundary stays valid past the plan, the interval just
stops being the narrowest one there.

The guarantee of the paper is **asymptotic**: it is a statement about large samples. How large is a question for
simulation, and the answer is the minimum below.

## Minimum

Nothing is decided until the smaller group of a pair can be expected to hold 30 effective events:

```
events = (Σy)² / Σy²  over both groups × n of the smaller group / (n0 + nk)      ≥ 30
```

For a conversion `(Σy)²/Σy²` is the number of converted participants, and those who did **not** convert must
pass the same bar. For revenue it is the number of buyers, reduced when a few of them bring most of the money.
The average order value additionally needs 30 effective orders in each group.

Identical variants, 28 daily looks up to the planned end, declared level 5%, any false decision in % of tests
(an excerpt, the `minimum` section of the script prints all cases):

| Variance | Split | Data | no minimum | 10 | 20 | **30** | 50 |
|---|---|---|---|---|---|---|---|
| usual | 1/1 | conversion 1%, 50 events planned | 1.04 | 1.03 | 0.85 | 0.65 | 0.10 |
| usual | 1/1 | conversion 30%, 50 events planned | 2.07 | 1.35 | 1.01 | 0.69 | 0.01 |
| usual | 9/1 | conversion 1%, 50 events planned | **6.19** | 3.05 | 2.02 | 1.35 | 0.26 |
| usual | 9/1 | conversion 30%, 50 events planned | **9.12** | 2.06 | 1.38 | 0.97 | 0.19 |
| usual | 9/1 | revenue, σ = 1.0, 200 buyers planned | **6.25** | **5.15** | 4.05 | 3.20 | 1.92 |
| usual | 9/1 | revenue, σ = 1.5, 1000 buyers planned | **6.28** | **6.00** | **5.36** | 4.24 | 2.96 |
| larger of two | 1/1 | conversion 1%, 50 events planned | 1.06 | 1.04 | 0.90 | 0.66 | 0.14 |
| larger of two | 9/1 | conversion 1%, 50 events planned | 0.39 | 0.39 | 0.36 | 0.28 | 0.07 |
| larger of two | 9/1 | revenue, σ = 1.0, 200 buyers planned | 0.17 | 0.17 | 0.17 | 0.17 | 0.13 |
| larger of two | 9/1 | revenue, σ = 1.5, 1000 buyers planned | 0.20 | 0.20 | 0.20 | 0.20 | 0.20 |

## Unequal groups

`v0/n0 + vk/nk` trusts the variance of a small group. At 90/10 a small group that has not met a large order yet
looks calm, gets a narrow interval and is called worse: rows "usual, 9/1" above. `v0/nk + vk/n0` equals using
one common variance for both groups. Taking the larger of the two brings identical variants back under the level.

## False decisions on identical variants

Shipped rule, declared level 5%. "False decision" means that at least one look called at least one variant better
or worse. The worst case of each group:

| Metric | Split | Cases | 28 days to the plan | 300 looks to the plan | 84 days (3× the plan) |
|---|---|---|---|---|---|
| conversion 1–97% | 1/1 | 35 | 1.34 | 1.87 | 2.26 |
| conversion 1–97% | 9/1 | 36 | 1.06 | 1.50 | 1.91 |
| conversion 1–97% | 1/9 | 36 | 1.05 | 1.77 | 1.80 |
| conversion 1–97% | 1/1/1/1 | 35 | 1.08 | 1.73 | 2.29 |
| net revenue, 3% buyers, log-normal σ 0.5–2 | 1/1 | 32 | 1.21 | 1.57 | 1.91 |
| net revenue | 9/1 | 32 | 0.96 | 0.96 | 1.98 |
| net revenue | 1/9 | 32 | 0.75 | 1.14 | 1.98 |
| net revenue | 1/1/1/1 | 32 | 1.06 | 1.33 | 1.95 |

Conversion: 20 000 tests per case at 28 days, 8000 past the plan, 3000 with 300 looks. Revenue: 1666 to 10 000 at
28 days, 555 to 3000 past the plan, 1666 to 3000 with 300 looks, fewer for larger tests. Two standard errors of the
simulation are about 0.2 percentage points for conversion at 28 days, 0.5 for most other cells and 1.2 for revenue
at 9/1 and 1/9 past the plan.

The numbers are far below 5% because the boundary protects an endless test, and a test that ends spends only a part
of the allowance. The price is the sample size below.

## Power and the price of peeking

Planned by `TestPlan::forConversion()` / `forRevenue()` for 80% power, 28 looks:

| Test | Planned | Found by the end, % | At the last look alone, % | Called worse, % | Median day found |
|---|---|---|---|---|---|
| conversion 2%, +10%, 1/1 | 308 970 | 84.8 | 80.0 | 0.00 | 16 |
| conversion 2%, +30%, 1/1 | 37 510 | 84.5 | 79.8 | 0.00 | 16 |
| conversion 1%, +100%, 1/1 | 8 868 | 84.8 | 80.3 | 0.00 | 17 |
| conversion 2%, +30%, 9/1 | 114 814 | 86.0 | 82.2 | 0.00 | 17 |
| conversion 2%, +30%, 1/1/1/1 | 90 325 | 84.2 | 80.0 | 0.36 ¹ | 17 |
| revenue σ = 1.0, +30% from larger orders, 1/1 | 80 506 | 85.0 | 80.0 | 0.00 | 16 |
| revenue σ = 1.5, +30% from larger orders, 1/1 | 283 231 | 89.8 | 84.4 | 0.00 | 14 |
| revenue σ = 1.0, +30% from more buyers, 1/1 | 80 506 | 91.5 | 88.0 | 0.00 | 14 |
| revenue σ = 1.0, +30% from larger orders, 9/1 | 269 517 | 87.3 | 84.6 | 0.00 | 17 |

¹ the other two variants, which are identical to the control.

10 000 tests per conversion row (two standard errors: 0.8), 1000 to 3000 per revenue row (up to 2.3).

The planned size is **1.91 times** that of a test that is looked at once, at its end (1.73 times with three variants
against a control). Half of the tests with the planned effect end near day 16 of 28, so the average test takes
about as long as a fixed one, and an unlucky one takes twice as long.

"Found by the end" counts the first look with a decision. A decision may disappear at a later look, so the caller has
to store the first one and stop: the column "at the last look alone" is what remains otherwise.

## Average order value

How often the true difference left the interval at some look; the variants may differ. 36 cases, σ 0.5–1.5, 100
and 500 buyers planned, 1.3 orders per buyer: at most 1.43% at 1/1 and 2.00% at 9/1 with a declared 5%.

## Known limit: revenue of a different shape

The level above is for **identical** variants. Variants can also have the same mean revenue but a different shape:
rarer and larger orders. Nobody is better, yet a decision is possible. Declared level 5%, any decision in %:

| Same mean, but the variant has | Buyers planned | 1/1: 28 days | 300 looks | 84 days (3× the plan) | 9/1: 28 days | 300 looks | 84 days (3× the plan) |
|---|---|---|---|---|---|---|---|
| half the buyers, double amounts | 1000 | 1.57 | 1.95 | 2.43 | 2.92 | 4.16 | 4.08 |
| a fifth of the buyers, 5× amounts | 200 | 2.77 | 3.50 | **5.15** | **8.70** | **10.22** | **12.43** |
| a fifth of the buyers, 5× amounts | 1000 | 3.38 | **5.10** | 4.65 | **7.80** | **10.64** | **8.76** |
| σ 1.5 instead of 1.0 | 1000 | 2.94 | 3.62 | 3.85 | **6.12** | **6.56** | **7.56** |
| σ 2.0 instead of 1.5 | 1000 | 4.14 | 4.70 | **6.60** | **5.72** | **5.56** | **9.96** |

Two standard errors are 0.3 to 0.8 at 1/1, up to 1.4 at 9/1 and 2.1 at 9/1 past the plan with 1000 buyers.

Nearly all of these decisions call the variant **worse**: its few very large orders have not come yet. By symmetry, a
small control with rarer and larger orders makes a variant look better. The opposite case, a small control against a
variant with rarer orders, stayed below 0.3%.

So for uncapped revenue with such a difference the declared level is **not** guaranteed: at 1/1 it holds up to the
planned end with a look a day, is reached with 300 looks and exceeded in a test that runs on past its plan; at 9/1 it
is exceeded in any case.

**A cap per participant solves it.** The net revenue of a participant is cut at a value fixed before the start. The
metric then is the mean of the cut revenue. How often its true difference left the interval at some look, in %:

| Same uncut mean, but the variant has | Split | Buyers planned | No cap: 28 days | 84 days | Cap at the 99th percentile ²: 28 days | 84 days | At the 95th: 28 days | 84 days |
|---|---|---|---|---|---|---|---|---|
| a fifth of the buyers, 5× amounts | 1/1 | 1000 | 3.98 | 4.65 | 1.05 | 2.45 | 1.05 | 2.23 |
| σ 2.0 instead of 1.5 | 1/1 | 1000 | 3.98 | **6.68** | 1.32 | 1.90 | 1.07 | 1.90 |
| a fifth of the buyers, 5× amounts | 9/1 | 200 | **10.32** | **12.22** | 1.43 | 2.25 | 0.12 | 0.50 |
| a fifth of the buyers, 5× amounts | 9/1 | 1000 | **8.52** | **9.96** | 1.24 | 2.16 | 0.24 | 0.72 |
| σ 1.5 instead of 1.0 | 9/1 | 1000 | **6.44** | **7.92** | 0.80 | 2.28 | 0.28 | 0.36 |
| σ 2.0 instead of 1.5 | 9/1 | 1000 | **5.84** | **10.32** | 0.24 | 1.20 | 0.24 | 0.60 |

² of the revenue of one buyer in the control. The worst of all 24 capped cases is 2.45%.

The price of a cap: the verdict is about the cut revenue, a change among the few largest buyers is not visible.

## Participants with an open window

Counting participants before their conversions could arrive (mean delay 5 days, identical variants) kept false
decisions at 0.60–1.55%, because the delay is the same for both. It is not safe in general: a variant that only
makes people buy **sooner** would look better until the windows close. The rule stays: only closed windows.

## Sample ratio check

For the planned shares `s` and `n` participants with the counts `x`, the odds against the planned split under a
Dirichlet prior centred at the plan with the weight of `k` participants are (eq. (3) of the paper)

```
O(k) = Γ(k) / Γ(k + n) × product over the variants of  Γ(k·s + x) / ( Γ(k·s) × s^x )
```

The check takes four priors at once:

```
O = 0.1 × O(10) + 0.1 × O(100) + 0.7 × O(1000) + 0.1 × O(10 000)
p = min(1, 1 / O),  alarm when p ≤ 0.01
```

**Why it is valid at every look.** While the split is correct, each `O(k)`, followed participant by participant, is
a non-negative martingale that starts at 1: it is a ratio of two likelihoods (Theorem 2.2). A sum of such
martingales with fixed shares that add up to 1 is one too, so by Ville's inequality `O` ever reaches 100 in at most
1% of tests, whatever the number of looks. Put otherwise, `O` is eq. (3) for a single prior, the mixture of the four.
The priors and their shares are constants. Chosen by the data seen so far, they would void the bound.

**Why four.** A prior of the weight `k` is the fastest for a share that is off by about `sqrt(s·(1 − s) / k)`: at
1/1 that is 1000 for a variant that keeps 90–95% of its participants and 10 for one that keeps half. With the single
prior of 1000 that this check began with, a split of 200 / 100 passed with p = 0.024, and such a test went on to a
verdict. A prior in a mixture pays `ln(1 / share)` of log-odds. That costs a few dozen participants where the loss is
gross and hundreds where it is small, so 1000, the fastest for tests of 10 000 to 1 000 000 participants, keeps 0.7
and the others have 0.1 each.

Participants of the whole test from which the alarm is raised when one variant keeps only a part of its
participants; expected counts, no noise (section `sensitivity`). The script rounds the counts to whole people and
takes the first alarm, so the numbers may be up to 3% below those of exact fractions (154 for the first row):

| Plan, who loses | Keeps | One prior of 1000, before | This check | Best single prior for this very loss | Knowing the true split |
|---|---|---|---|---|---|
| 1/1, the variant | 50% | 337 | **151** | 109 | 82 |
| | 60% | 473 | **265** | 198 | 146 |
| | 70% | 734 | **523** | 397 | 295 |
| | 80% | 1 396 | **1 263** | 1 018 | 745 |
| | 90% | 4 780 | **4 905** | 4 586 | 3 324 |
| | 95% | 19 558 | **20 244** | 19 359 | 14 008 |
| | 99% | 620 442 | **618 595** | 505 520 | 364 738 |
| 9/1, the small one | 50% | 801 | **539** | 405 | 311 |
| | 70% | 1 723 | **1 600** | 1 308 | 976 |
| | 90% | 13 380 | **13 951** | 13 380 | 9 755 |
| | 99% | 1 850 837 | **1 841 402** | 1 409 884 | 1 018 594 |
| 1/1/1/1, one of four | 50% | 493 | **332** | 255 | 134 |
| | 70% | 1 080 | **1 013** | 828 | 440 |
| | 90% | 8 903 | **9 301** | 8 708 | 4 588 |
| | 99% | 1 668 502 | **1 518 630** | 928 210 | 487 947 |

The last column is a likelihood ratio that knows the true split in advance: nothing valid at every look at this
level is faster. The column before it is the best that one prior can do when it is tuned to exactly this loss. So a
variant that lost a tenth cannot be seen much before 4600 participants by any prior; the mixture sees it 3% later
than the single prior did, and a variant that lost a half 2.2 times sooner. In no row of the script is the mixture
more than 4.5% slower than the single prior was.

With noise: alarms in % of tests (median look of the alarm), declared 1% for a correct split (section `split`):

| Split | Participants, looks | One prior of 1000, before | This check | Chi-squared at 0.1%, repeated |
|---|---|---|---|---|
| 1/1, correct | 300, 30 | 0.00 | 0.01 | 0.76 |
| 1/1, correct | 3 000, 300 | 0.00 | 0.05 | 1.38 |
| 1/1, correct | 10 000, 30 | 0.24 | 0.25 | 0.97 |
| 1/1, correct | 1 000 000, 300 | 0.40 | 0.38 | 2.15 |
| 9/1, correct | 100 000, 300 | 0.75 | 0.78 | 2.30 |
| 99/1, correct | 30 000, 300 | 0.35 | 0.38 | 2.73 |
| 1/1/1/1, correct | 100 000, 300 | 0.62 | 0.50 | 2.10 |
| the variant keeps 50% | 150, 15 | 0.0 | 52.8 (11) | 83.5 (8) |
| the variant keeps 50% | 300, 30 | 25.7 (28) | 97.1 (15) | 99.7 (9) |
| the variant keeps 70% | 600, 30 | 24.0 (27) | 66.4 (20) | 89.0 (15) |
| the variant keeps 70% | 1 000, 30 | 88.0 (22) | 95.6 (15) | 99.1 (10) |
| the variant keeps 80% | 1 500, 30 | 60.8 (23) | 68.8 (20) | 88.7 (15) |
| the variant keeps 90% | 6 000, 30 | 72.9 (19) | 70.9 (19) | 83.1 (16) |
| 9/1, the small one keeps 50% | 600, 30 | 9.8 (29) | 64.5 (21) | 81.7 (18) |
| one of four keeps 50% | 400, 20 | 19.7 (19) | 80.6 (13) | 93.8 (11) |
| 51/49 instead of 50/50 | 100 000, 30 | 99.7 (10) | 99.7 (10) | 100 (8) |
| 52/48 instead of 50/50 | 20 000, 30 | 98.7 (12) | 98.3 (12) | 99.5 (10) |
| 50.5/49.5 instead of 50/50 | 300 000, 30 | 95.9 (13) | 95.9 (13) | 98.9 (10) |
| 91/9 instead of 90/10 | 50 000, 30 | 100 (7) | 100 (7) | 100 (6) |
| one of four loses 6% | 100 000, 30 | 100 (8) | 100 (8) | 100 (6) |

10 000 tests per row with up to 30 looks, 4000 with 300. Two standard errors are up to 0.3 percentage points for
the false alarms and up to 1 for the shares found. The chi-squared test is here only for scale: repeated, it has no
level, and its false alarms are 8 to 27 times its 0.1%.

The PHP code itself, with a look after every participant or after every batch, 1000 looks and 3000 tests each
(2026-12-30): 1/1 after every participant 0.00%, after every 10 participants 0.30%; 99/1 after every participant
0.03%, after every 100 participants 0.57%; 1/1/1/1 after every 20 participants 0.60%. `tests/SimulationTest.php`
keeps a short seeded version of it.

The package runs the check twice, on assigned and on measured participants, 1% each. When the measured ones are just
the earlier part of the assigned ones, both see the same split. With separate causes the two together may reach 2%.

A passed check is not a proof: the first table says from how many participants a loss can be seen at all.

## Not covered

- Participants must be independent. One person counted as several participants makes every interval too narrow.
- Amounts were simulated as log-normal with σ up to 2. A shop with a heavier tail needs a cap per participant
  even more.
- The level is measured, not proven, for the samples a real test has.

## Reproduce

```bash
docker run --rm -v "$PWD":/w -w /w python:3.12-slim sh -c \
  'pip install -q numpy scipy && for s in conversion revenue minimum shapes cap power order-value late split sensitivity; do python tools/simulate.py $s; done'
```

Every section takes from a second to about four minutes. `replay` rewrites `fixtures/looks.json`, and
`fixtures/reference.py` rewrites `fixtures/reference.json` (also needs statsmodels).
