"""Reference values for the PHP tests, computed with NumPy, SciPy and statsmodels.

Written from the papers, not from the PHP code: per-participant samples are generated here and every
variance is taken from the raw sample, while the PHP code only ever sees the sums.

  [ACS] Waudby-Smith, Arbour, Sinha, Kennedy, Ramdas, arXiv:2103.06476v9: eq. (8), eq. (49), Prop. 3.5
  [LM]  Lindon, Malek, arXiv:2011.03567v2: eq. (3), Theorem 2.2

Run (writes reference.json next to this file):
  docker run --rm -v "$PWD/fixtures":/w -w /w python:3.12-slim \
    sh -c 'pip install -q numpy scipy statsmodels && python reference.py'
"""
import json
import math
import pathlib

import numpy as np
from scipy import optimize, special, stats
from statsmodels.stats.weightstats import CompareMeans, DescrStatsW

rng = np.random.default_rng(20261229)


# --- [ACS] -----------------------------------------------------------------------------------------
def rho_exact(t_star, alpha):
    """eq. (49): the rho that makes the boundary tightest at t_star."""
    w = special.lambertw(-(alpha**2) * math.exp(-1), k=-1).real
    return math.sqrt((-w - 1) / t_star)


def boundary(t, rho, alpha):
    """The factor of sigma-hat in eq. (8)."""
    r = t * rho**2 + 1
    return math.sqrt(2 * r / (t**2 * rho**2) * math.log(math.sqrt(r) / alpha))


def pair(z0, z1, estimate, t_star, alpha):
    """Interval for a difference of two asymptotically linear estimators given their raw influence values."""
    n0, n1 = len(z0), len(z1)
    v0, v1 = np.var(z0, ddof=1), np.var(z1, ddof=1)
    welch = v0 / n0 + v1 / n1
    swapped = v0 / n1 + v1 / n0
    t = n0 + n1
    # eq. (8) is stated for sigma-hat / sqrt(t) as the standard error of the mean of t observations
    half = math.sqrt(max(welch, swapped) * t) * boundary(t, rho_exact(t_star, alpha), alpha)
    return dict(estimate=estimate, lower=estimate - half, upper=estimate + half, welch=welch, swapped=swapped)


# --- special functions -----------------------------------------------------------------------------
quantiles = [
    dict(p=p, z=float(stats.norm.ppf(p)))
    for p in [1e-300, 1e-100, 1e-20, 1e-12, 1e-6, 0.001, 0.01, 0.024, 0.074, 0.076, 0.2, 0.425, 0.5, 0.6, 0.8, 0.9,
              0.924, 0.926, 0.95, 0.975, 0.99, 0.999, 0.999999, 1 - 1e-12]
]
log_gammas = [
    dict(x=x, value=float(special.gammaln(x)))
    for x in [0.01, 0.1, 0.5, 1.0, 1.5, 2.0, 2.5, 3.3, 7.0, 9.99, 10.0, 10.5, 50.0, 123.456, 1000.0, 54321.5, 1e6,
              1e7 + 0.25, 1e9]
]

# --- boundary --------------------------------------------------------------------------------------
boundaries = []
for alpha in [0.2, 0.05, 0.01, 0.05 / 6, 0.001]:
    for t_star in [500, 20_000, 1_000_000]:
        for share in [0.01, 0.1, 0.5, 1.0, 3.0, 20.0]:
            t = max(2, round(t_star * share))
            boundaries.append(dict(errorLevel=alpha, planned=t_star, participants=t,
                                   critical=boundary(t, rho_exact(t_star, alpha), alpha) * math.sqrt(t)))

# --- means: conversion and revenue -----------------------------------------------------------------
conversions = []
for name, n0, c0, n1, c1, planned, share, alpha in [
    ("typical", 10_000, 200, 10_050, 271, 40_000, 1.0, 0.05),
    ("clear winner", 20_000, 400, 20_000, 560, 40_000, 1.0, 0.05),
    ("nine to one", 90_300, 1_810, 9_900, 150, 100_000, 1.0, 0.05),
    ("one to nine, one of three pairs", 9_900, 150, 90_300, 1_810, 300_000, 0.5, 0.05 / 3),
    ("high rate", 4_000, 3_880, 4_100, 3_990, 8_000, 1.0, 0.01),
    ("variant without conversions", 5_000, 150, 5_000, 0, 10_000, 1.0, 0.05),
    ("past the plan", 60_000, 1_800, 60_000, 1_950, 40_000, 1.0, 0.05),
]:
    a = np.r_[np.ones(c0), np.zeros(n0 - c0)]
    b = np.r_[np.ones(c1), np.zeros(n1 - c1)]
    result = pair(a, b, b.mean() - a.mean(), planned * share, alpha)
    check = CompareMeans(DescrStatsW(b), DescrStatsW(a)).std_meandiff_separatevar ** 2
    assert abs(check / result["welch"] - 1) < 1e-9, name
    conversions.append(dict(name=name, control=[n0, c0], variant=[n1, c1], pairPlanned=planned * share, errorLevel=alpha,
                            lift=float(b.mean() / a.mean() - 1), **result))


def shopper(n, buyers, mu, sigma, repeat):
    """Net revenue in minor units and the number of orders for every participant, buyer or not."""
    orders = np.where(rng.random(n) < buyers, 1 + rng.poisson(repeat, n), 0)
    net = np.zeros(n)
    for i in np.flatnonzero(orders):
        net[i] = np.round(rng.lognormal(mu, sigma, orders[i]) * 100).sum()
    return net, orders.astype(float)


def sums(y, x):
    return dict(participants=len(y), net=int(y.sum()), netSquares=float((y * y).sum()), orders=int(x.sum()),
                orderSquares=float((x * x).sum()), products=float((y * x).sum()))


revenues = []
for name, n0, n1, b0, b1, sigma, uplift, planned, alpha in [
    ("typical", 12_000, 12_100, 0.05, 0.05, 1.0, 1.0, 30_000, 0.05),
    ("winner", 30_000, 30_000, 0.04, 0.06, 0.8, 1.1, 60_000, 0.05),
    ("nine to one, heavy tail", 45_000, 5_000, 0.04, 0.04, 1.4, 1.0, 50_000, 0.05),
    ("one to nine", 5_000, 45_000, 0.05, 0.04, 1.2, 1.0, 60_000, 0.025),
]:
    y0, x0 = shopper(n0, b0, 3.0, sigma, 0.2)
    y1, x1 = shopper(n1, b1, 3.0 + math.log(uplift), sigma, 0.2)
    mean = pair(y0, y1, y1.mean() - y0.mean(), planned, alpha)
    check = CompareMeans(DescrStatsW(y1), DescrStatsW(y0)).std_meandiff_separatevar ** 2
    assert abs(check / mean["welch"] - 1) < 1e-9, name
    # [ACS] Prop. 3.5, the delta method: the influence value of a ratio of means is (y - r x) / mean(x)
    r0, r1 = y0.sum() / x0.sum(), y1.sum() / x1.sum()
    ratio = pair((y0 - r0 * x0) / x0.mean(), (y1 - r1 * x1) / x1.mean(), r1 - r0, planned, alpha)
    # the textbook form of the same variance
    c = np.cov(y0, x0)
    textbook = (c[0, 0] - 2 * r0 * c[0, 1] + r0**2 * c[1, 1]) / x0.mean() ** 2
    assert abs(textbook / np.var((y0 - r0 * x0) / x0.mean(), ddof=1) - 1) < 1e-9, name
    revenues.append(dict(name=name, control=sums(y0, x0), variant=sums(y1, x1), pairPlanned=planned, errorLevel=alpha,
                         lift=float(y1.mean() / y0.mean() - 1), mean=mean, averageOrderValue=ratio))

# --- [LM] ------------------------------------------------------------------------------------------
# concentration of the Dirichlet prior -> its share of the mixture; a mixture of likelihoods is a likelihood,
# so the mixture of the Bayes factors of eq. (3) is the Bayes factor of the mixed prior
PRIORS = {10: 0.1, 100: 0.1, 1_000: 0.7, 10_000: 0.1}


def bayes_factor_log(counts, theta, concentration):
    """eq. (3) as a ratio of two likelihoods; the multinomial coefficient cancels out.

    The gamma functions are written out as products, Gamma(a + x) / Gamma(a) = a (a + 1) ... (a + x - 1), so the
    only library function is the logarithm, and the terms are added without rounding. With ten million
    participants the terms are near 1e8 and the result near 1: a gamma function in doubles loses 1e-8 there.
    """
    n = int(counts.sum())
    terms = [-np.log(concentration + np.arange(n))]
    for share, count in zip(theta, counts.tolist()):
        terms += [np.log(concentration * share + np.arange(count)), np.full(count, -math.log(share))]
    written_out = math.fsum(np.concatenate(terms).tolist())
    if n > 0:
        by_scipy = float(stats.dirichlet_multinomial.logpmf(counts, concentration * theta, n) - stats.multinomial.logpmf(counts, n, theta))
        assert abs(by_scipy - written_out) <= 1e-9 + 1e-15 * n * math.log(n), (counts, concentration, by_scipy, written_out)
    return written_out


sample_ratios = []
for weights, counts in [
    ([1, 1], [5_000, 5_000]), ([1, 1], [5_000, 5_300]), ([1, 1], [5_000, 5_400]), ([9, 1], [90_000, 10_400]),
    ([9, 1], [90_000, 11_000]), ([1, 1, 1, 1], [2_500, 2_510, 2_490, 0]), ([1, 2, 1], [10_100, 20_000, 9_950]),
    ([1, 1], [0, 0]), ([1, 1], [3, 0]), ([999, 1], [99_900, 180]), ([1, 1], [5_000_000, 5_012_000]),
    # a small test with a gross imbalance: the wide priors decide
    ([1, 1], [200, 100]), ([1, 1], [100, 51]), ([1, 1], [100, 53]), ([1, 1], [30, 12]), ([1, 1], [14, 0]),
    ([9, 1], [500, 28]), ([1, 1, 1, 1], [90, 90, 90, 45]), ([99, 1], [700, 0]),
    # in between: the prior of 100 decides
    ([1, 1], [310, 215]), ([1, 1], [700, 560]), ([2, 1], [1_000, 400]),
    # a large test with a small imbalance: the prior of 10 000 decides
    ([1, 1], [350_000, 346_500]), ([1, 1, 1, 1], [90_000, 90_000, 90_000, 88_300]),
]:
    theta = np.array(weights, float) / sum(weights)
    counts = np.array(counts)
    parts = {c: bayes_factor_log(counts, theta, c) for c in PRIORS}
    log_odds = float(special.logsumexp(list(parts.values()), b=list(PRIORS.values())))
    leading = max(PRIORS, key=lambda c: math.log(PRIORS[c]) + parts[c])
    sample_ratios.append(dict(weights=weights, counts=counts.tolist(), logOdds=log_odds, leadingPrior=leading,
                              pValue=min(1.0, math.exp(-log_odds))))
assert {case["leadingPrior"] for case in sample_ratios} == set(PRIORS), "every prior must decide some case"


# --- planning --------------------------------------------------------------------------------------
def planned_total(weights, var0, var1, delta, alpha, power, events_rate):
    """Smallest total whose final look alone has the power: solved numerically from the decision rule."""
    w = np.array(weights, float) / sum(weights)
    comparisons = len(w) - 1
    a = alpha / comparisons
    need = 0.0
    for k in range(1, len(w)):
        def gap(total):
            n0, n1 = total * w[0], total * w[k]
            se = math.sqrt(max(var0 / n0 + var1 / n1, var0 / n1 + var1 / n0))
            t = n0 + n1
            critical = boundary(t, rho_exact(t, a), a) * math.sqrt(t)
            return delta / se - critical - stats.norm.ppf(power)
        need = max(need, optimize.brentq(gap, 2, 1e13, xtol=1e-9, rtol=1e-14), 45 / (events_rate * min(w[0], w[k])))
    return need


conversion_plans = []
for weights, rate, lift, alpha, power in [
    ([1, 1], 0.02, 0.1, 0.05, 0.8), ([1, 1], 0.03, 0.2, 0.05, 0.9), ([9, 1], 0.02, 0.2, 0.05, 0.8),
    ([1, 9], 0.02, 0.2, 0.05, 0.8), ([1, 1, 1, 1], 0.05, 0.1, 0.05, 0.8), ([1, 1], 0.01, 3.0, 0.05, 0.8),
    ([3, 1, 2], 0.6, 0.05, 0.01, 0.95), ([1, 1], 0.9, 0.11, 0.05, 0.8),
]:
    p, q = rate, rate * (1 + lift)
    middle = (p + q) / 2
    total = planned_total(weights, p * (1 - p), q * (1 - q), q - p, alpha, power, min(middle, 1 - middle))
    conversion_plans.append(dict(weights=weights, rate=rate, lift=lift, errorLevel=alpha, power=power, total=total))

revenue_plans = []
for weights, mean, sd, lift, alpha, power in [
    ([1, 1], 150.0, 1500.0, 0.1, 0.05, 0.8), ([4, 1], 80.0, 1200.0, 0.3, 0.05, 0.8),
    ([1, 1, 1], 150.0, 900.0, 0.2, 0.05, 0.9), ([1, 1], 100.0, 1000.0, 4.0, 0.05, 0.8),
]:
    total = planned_total(weights, sd**2, (sd * (1 + lift)) ** 2, mean * lift, alpha, power,
                          mean**2 / (mean**2 + sd**2))
    revenue_plans.append(dict(weights=weights, mean=mean, deviation=sd, lift=lift, errorLevel=alpha, power=power,
                              total=total))

out = pathlib.Path(__file__).with_name("reference.json")
out.write_text(json.dumps(dict(quantiles=quantiles, logGammas=log_gammas, boundaries=boundaries, conversions=conversions,
                               revenues=revenues, sampleRatios=sample_ratios, conversionPlans=conversion_plans,
                               revenuePlans=revenue_plans), indent=1) + "\n")
print("written", out.stat().st_size, "bytes")
