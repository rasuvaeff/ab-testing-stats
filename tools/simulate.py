"""Simulations behind docs/method.md. Not a test: every section takes from seconds to about four minutes.

The decision rule is written here once more, in NumPy and from the papers, so that the PHP code has something
to be compared with. `replay` stores random looks together with the decisions of this script, and
tests/ReplayTest.php feeds them to the PHP code.

  docker run --rm -v "$PWD":/w -w /w python:3.12-slim \
    sh -c 'pip install -q numpy scipy && python tools/simulate.py <section>'

Sections: conversion, revenue, minimum, shapes, cap, power, order-value, late, split, sensitivity, replay
"""
import json
import math
import pathlib
import sys
import time

import numpy as np
from scipy import special, stats

ALPHA = 0.05
MINIMUM = 30
np.seterr(all="ignore")
rng = np.random.default_rng(20261229)


# --- the rule ----------------------------------------------------------------------------------------
def tuning(alpha):
    return -special.lambertw(-(alpha**2) / math.e, k=-1).real - 1


def critical(t, planned, alpha):
    x = tuning(alpha) * t / planned
    return np.sqrt(2 * (x + 1) / x * np.log(np.sqrt(x + 1) / alpha))


class Looks:
    """Cumulative sums, shape (tests, looks, variants). x is the denominator, one per participant by default."""

    def __init__(self, n, y, yy, x=None, xx=None, xy=None, rate=False):
        self.n, self.y, self.yy, self.rate = n.astype(float), y.astype(float), yy.astype(float), rate
        self.x = self.n if x is None else x
        self.xx = self.n if xx is None else xx
        self.xy = self.y if xy is None else xy

    def events(self, k):
        n = self.n[..., 0] + self.n[..., k]
        share = np.minimum(self.n[..., 0], self.n[..., k]) / n
        y, yy = self.y[..., 0] + self.y[..., k], self.yy[..., 0] + self.yy[..., k]
        events = np.nan_to_num(y * y / yy)
        return (np.minimum(events, n - y) if self.rate else events) * share

    def interval(self, k, shares, planned, alpha, guard=True):
        value = self.y / self.x
        residual = np.maximum(self.yy - 2 * value * self.xy + value**2 * self.xx, 0)
        v = residual / (self.n - 1) * (self.n / self.x) ** 2
        n0, nk, v0, vk = self.n[..., 0], self.n[..., k], v[..., 0], v[..., k]
        variance = v0 / n0 + vk / nk
        if guard:
            variance = np.fmax(variance, v0 / nk + vk / n0)
        estimate = value[..., k] - value[..., 0]
        half = critical(n0 + nk, planned * (shares[0] + shares[k]), alpha) * np.sqrt(variance)
        return estimate, estimate - half, estimate + half


def ever(looks, shares, planned, minimum=MINIMUM, truth=None, guard=True, alpha=ALPHA):
    """Share of tests where some look puts the truth below or above the interval of some variant."""
    variants = looks.n.shape[-1]
    low = np.zeros(looks.n.shape[:2], bool)
    high = low.copy()
    for k in range(1, variants):
        _, lower, upper = looks.interval(k, shares, planned, alpha / (variants - 1), guard)
        ready = looks.events(k) >= minimum
        real = 0.0 if truth is None else truth[k]
        low |= ready & (lower > real)
        high |= ready & (upper < real)
    return low.any(1), high.any(1), low[:, -1]


# --- the data ----------------------------------------------------------------------------------------
def visitors(weights, planned, days, tests, until=None):
    shares = np.array(weights, float) / sum(weights)
    return shares, np.stack([rng.multinomial(max(1, planned // days), shares, size=tests) for _ in range(until or days)], 1)


def convert(inc, rates):
    c = rng.binomial(inc, rates).cumsum(1)
    return Looks(inc.cumsum(1), c, c, rate=True)


def shop(inc, buyers, sigma, scale=1.0, repeat=0.0, cap=None):
    """Log-normal order amounts with median `scale`; `repeat` is the mean number of extra orders per buyer."""
    variants = inc.shape[-1]
    buyers, sigma, scale = (np.broadcast_to(np.array(a, float), (variants,)) for a in (buyers, sigma, scale))
    b = rng.binomial(inc, buyers).ravel()
    cell = np.repeat(np.arange(b.size), b)
    orders = 1 + (rng.poisson(repeat, cell.size) if repeat else np.zeros(cell.size, int))
    person = np.repeat(np.arange(cell.size), orders)
    arm = (cell % variants)[person]
    y = np.bincount(person, np.exp(rng.normal(size=person.size) * sigma[arm]) * scale[arm], cell.size)
    if cap is not None:
        y = np.minimum(y, cap)
    total = lambda values: np.bincount(cell, values, b.size).reshape(inc.shape).cumsum(1)
    n = inc.cumsum(1)
    return Looks(n, total(y), total(y * y)), Looks(n, total(y), total(y * y), total(orders), total(orders**2), total(y * orders))


def percent(*values):
    return " ".join(f"{100 * float(np.mean(v)):6.2f}" for v in values)


# --- sections ----------------------------------------------------------------------------------------
def conversion():
    print("Identical variants, conversion. Any false decision, better, worse, in % of tests; declared 5%")
    for weights in ([1, 1], [9, 1], [1, 9], [1, 1, 1, 1]):
        for rate in (0.01, 0.03, 0.3, 0.97):
            for events in (50, 200, 1000):
                planned = int(events / (min(rate, 1 - rate) * min(weights) / sum(weights)))
                for label, days, until, tests in (("28 days", 28, 28, 20_000), ("28 days, run to 84", 28, 84, 8_000), ("300 looks", 300, 300, 3_000)):
                    if planned < 3 * days:
                        continue
                    shares, inc = visitors(weights, planned, days, tests, until)
                    low, high, _ = ever(convert(inc, rate), shares, planned)
                    print(f"{'/'.join(map(str, weights)):8} rate {rate:<5} {events:5} events planned  {label:19} {percent(low | high, low, high)}")


SCHEDULES = (("28 days", 28, 28), ("run to 84", 28, 84), ("300 looks", 300, 300))


def affordable(planned, days, until, most):
    """At most 25 million buyers at once."""
    return int(min(most, 2.5e7 / (planned * 0.03 * until / days)))


def revenue():
    print("Identical variants, net revenue, 3% buyers. Any false decision, better, worse, in % of tests; declared 5%")
    for weights in ([1, 1], [9, 1], [1, 9], [1, 1, 1, 1]):
        for sigma in (0.5, 1.0, 1.5, 2.0):
            for buyers in (100, 400, 1500):
                planned = int(buyers / (0.03 * min(weights) / sum(weights)))
                for label, days, until in SCHEDULES:
                    if days == 300 and buyers == 100:
                        continue
                    tests = affordable(planned, days, until, 10_000 if until == 28 else 3_000)
                    shares, inc = visitors(weights, planned, days, tests, until)
                    low, high, _ = ever(shop(inc, 0.03, sigma)[0], shares, planned)
                    print(f"{'/'.join(map(str, weights)):8} sigma {sigma} {buyers:5} buyers planned  {label:9} {tests:6} tests {percent(low | high, low, high)}", flush=True)


def minimum():
    print("Why the rule is what it is: any false decision in % by the minimum of effective events")
    print(f"{'':44} minimum: {'none':>6} {10:6} {20:6} {30:6} {50:6}")
    for guard, name in ((False, "usual variance"), (True, "larger of two")):
        for weights in ([1, 1], [9, 1]):
            for label, planned, make in (
                ("conversion 1%, 50 planned", lambda w: int(50 / (0.01 * w)), lambda inc: convert(inc, 0.01)),
                ("conversion 30%, 50 planned", lambda w: int(50 / (0.3 * w)), lambda inc: convert(inc, 0.3)),
                ("revenue sigma 1.0, 200 buyers", lambda w: int(200 / (0.03 * w)), lambda inc: shop(inc, 0.03, 1.0)[0]),
                ("revenue sigma 1.5, 1000 buyers", lambda w: int(1000 / (0.03 * w)), lambda inc: shop(inc, 0.03, 1.5)[0]),
            ):
                total = planned(min(weights) / sum(weights))
                shares, inc = visitors(weights, total, 28, 20_000 if "conv" in label else int(min(6_000, 2.5e7 / (total * 0.03))))
                looks = make(inc)
                rates = [np.logical_or(*ever(looks, shares, total, m, guard=guard)[:2]) for m in (1e-9, 10, 20, 30, 50)]
                print(f"{name:14} {'/'.join(map(str, weights)):4} {label:32} {percent(*rates)}", flush=True)


def shapes():
    print("Equal mean revenue, different shape: the variants are not identical, but no one is better.")
    print("Any decision, better, worse, in %")
    mean = lambda s: math.exp(s * s / 2)
    for weights in ([1, 1], [9, 1], [1, 9]):
        for name, buyers, sigma, scale in (
            ("half the buyers, double amounts", [0.03, 0.015], [1, 1], [1, 2]),
            ("a fifth of the buyers, x5", [0.03, 0.006], [1, 1], [1, 5]),
            ("sigma 1.0 against 1.5", [0.03, 0.03], [1, 1.5], [1, mean(1) / mean(1.5)]),
            ("sigma 1.5 against 2.0", [0.03, 0.03], [1.5, 2], [1, mean(1.5) / mean(2)]),
        ):
            for count in (200, 1000):
                planned = int(count / (0.03 * min(weights) / sum(weights)))
                for label, days, until in SCHEDULES:
                    tests = affordable(planned, days, until, 8_000 if until == 28 else 4_000)
                    shares, inc = visitors(weights, planned, days, tests, until)
                    low, high, _ = ever(shop(inc, buyers, sigma, scale)[0], shares, planned)
                    print(f"{'/'.join(map(str, weights)):4} {name:33} {count:5} buyers planned  {label:9} {tests:6} tests {percent(low | high, low, high)}", flush=True)


def cap():
    print("The same shapes with the revenue of a participant cut at a fixed value: the true difference (of the cut")
    print("revenue, no longer zero) left the interval at some look, in %; no cap, cap at the 99th percentile of the")
    print("orders of the control, at the 95th")
    mean = lambda s: math.exp(s * s / 2)

    def cut_mean(buyers, sigma, scale, limit):
        if limit is None:
            return buyers * scale * mean(sigma)
        z = math.log(limit / scale) / sigma
        return buyers * (scale * mean(sigma) * stats.norm.cdf(z - sigma) + limit * stats.norm.sf(z))

    for weights in ([1, 1], [9, 1]):
        for name, buyers, sigma, scale in (
            ("a fifth of the buyers, x5", [0.03, 0.006], [1, 1], [1, 5]),
            ("sigma 1.0 against 1.5", [0.03, 0.03], [1, 1.5], [1, mean(1) / mean(1.5)]),
            ("sigma 1.5 against 2.0", [0.03, 0.03], [1.5, 2], [1, mean(1.5) / mean(2)]),
        ):
            for count in (200, 1000):
                planned = int(count / (0.03 * min(weights) / sum(weights)))
                for label, days, until in SCHEDULES[:2]:
                    cells = []
                    for quantile in (None, 0.99, 0.95):
                        limit = None if quantile is None else math.exp(sigma[0] * stats.norm.ppf(quantile))
                        truth = [cut_mean(b, s, m, limit) for b, s, m in zip(buyers, sigma, scale)]
                        shares, inc = visitors(weights, planned, days, affordable(planned, days, until, 4_000), until)
                        looks = shop(inc, buyers, sigma, scale, cap=limit)[0]
                        low, high, _ = ever(looks, shares, planned, truth=[0, truth[1] - truth[0]])
                        cells.append(low | high)
                    print(f"{'/'.join(map(str, weights)):4} {name:27} {count:5} buyers planned  {label:9} {percent(*cells)}", flush=True)


def plan(weights, v0, vk, difference, power, events_rate):
    shares = np.array(weights, float) / sum(weights)
    alpha = ALPHA / (len(weights) - 1)
    distance = math.sqrt(tuning(alpha) + 1) + stats.norm.ppf(power)
    return math.ceil(max(max(
        distance**2 * max(v0 / shares[0] + vk / s, v0 / s + vk / shares[0]) / difference**2,
        45 / (events_rate * min(shares[0], s))) for s in shares[1:]))


def power():
    print("Tests planned for 80% power. Found by the end, found at the last look alone, called worse, in %; median day found of 28;")
    print("planned size against a fixed-horizon test looked at once")
    z = lambda a: stats.norm.ppf(1 - a / 2) + stats.norm.ppf(0.8)

    def show(label, looks, shares, planned, fixed):
        low, high, last = ever(looks, shares, planned)
        _, lower, _ = looks.interval(1, shares, planned, ALPHA / (len(shares) - 1))
        found = (looks.events(1) >= MINIMUM) & (lower > 0)
        day = np.median(np.where(found.any(1), found.argmax(1) + 1, 99))
        print(f"{label} planned {planned:9} {percent(found.any(1), found[:, -1], high)}  day {day:3.0f}  x{planned / fixed:.2f}", flush=True)

    for weights in ([1, 1], [9, 1], [1, 1, 1, 1]):
        for rate, lift in ((0.02, 0.1), (0.02, 0.3), (0.01, 1.0), (0.3, 0.05)):
            better = rate * (1 + lift)
            planned = plan(weights, rate * (1 - rate), better * (1 - better), better - rate, 0.8, (rate + better) / 2)
            shares, inc = visitors(weights, planned, 28, 10_000)
            rates = np.full(len(weights), rate)
            rates[1] = better
            fixed = z(ALPHA / (len(weights) - 1)) ** 2 * (rate * (1 - rate) / shares[0] + better * (1 - better) / shares[1]) / (better - rate) ** 2
            show(f"conversion {'/'.join(map(str, weights)):8} {rate:<5} +{100 * lift:3.0f}%      ", convert(inc, rates), shares, planned, fixed)
    for weights in ([1, 1], [9, 1]):
        for sigma, tests in ((1.0, 3_000), (1.5, 1_000)):
            mean, square = 0.03 * math.exp(sigma**2 / 2), 0.03 * math.exp(2 * sigma**2)
            variance = square - mean**2
            planned = plan(weights, variance, variance * 1.3**2, 0.3 * mean, 0.8, mean**2 / square)
            shares, inc = visitors(weights, planned, 28, min(tests, int(4e7 / (planned * 0.03))))
            fixed = z(ALPHA) ** 2 * (variance / shares[0] + 1.69 * variance / shares[1]) / (0.3 * mean) ** 2
            for name, buyers, scale in (("larger orders", 0.03, [1, 1.3]), ("more buyers", [0.03, 0.039], 1.0)):
                show(f"revenue {'/'.join(map(str, weights)):4} sigma {sigma} +30% {name:13}", shop(inc, buyers, sigma, scale)[0], shares, planned, fixed)


def order_value():
    print("Average order value: the true difference left the interval at some look, in % of tests; declared 5%")
    for weights in ([1, 1], [9, 1]):
        for sigma in (0.5, 1.0, 1.5):
            for name, buyers, scale in (("identical", 0.03, 1.0), ("more buyers", [0.03, 0.04], 1.0), ("larger orders", 0.03, [1.0, 1.3])):
                for count in (100, 500):
                    planned = int(count / (0.03 * min(weights) / sum(weights)))
                    shares, inc = visitors(weights, planned, 28, int(min(6_000, 2.5e7 / (planned * 0.03))))
                    mean, ratio = shop(inc, buyers, sigma, scale, repeat=0.3)
                    values = np.exp(sigma**2 / 2) * np.broadcast_to(np.array(scale, float), (2,))
                    _, lower, upper = ratio.interval(1, shares, planned, ALPHA)
                    ready = (mean.events(1) >= MINIMUM) & ((ratio.x**2 / ratio.xx).min(-1) >= MINIMUM)
                    truth = values[1] - values[0]
                    print(f"{'/'.join(map(str, weights)):4} sigma {sigma} {name:14} {count:4} buyers planned {percent((ready & ((lower > truth) | (upper < truth))).any(1))}", flush=True)


def late():
    print("Open attribution windows: participants are counted at once, conversions come later (mean 5 days, identical variants)")
    for weights in ([1, 1], [9, 1]):
        for events in (100, 1000):
            days, tests, rate = 28, 10_000, 0.02
            planned = int(events / (rate * min(weights) / sum(weights)))
            shares, inc = visitors(weights, planned, days, tests)
            coming = rng.binomial(inc, rate)
            converted = np.zeros(inc.shape, int)
            for day in range(days):
                left = coming[:, day]
                for later in range(day, days):
                    now = rng.binomial(left, 1 - math.exp(-1 / 5))
                    converted[:, later] += now
                    left = left - now
            c = converted.cumsum(1)
            low, high, _ = ever(Looks(inc.cumsum(1), c, c, rate=True), shares, planned)
            print(f"{'/'.join(map(str, weights)):4} {events:5} conversions planned {percent(low | high, low, high)}")


# concentration of a Dirichlet prior in participants -> its share of the mixture, SampleRatioCheck::PRIORS
PRIORS = {10: 0.1, 100: 0.1, 1_000: 0.7, 10_000: 0.1}
EQUAL = {10: 0.25, 100: 0.25, 1_000: 0.25, 10_000: 0.25}


def split_p(counts, shares, priors=PRIORS):
    """[LM] eq. (3) for every prior; the odds are averaged with the shares of the mixture."""
    total = counts.sum(-1)
    odds = 0.0
    for concentration, weight in priors.items():
        prior = concentration * shares
        log_odds = (special.gammaln(prior + counts) - special.gammaln(prior) - counts * np.log(shares)).sum(-1)
        odds = odds + weight * np.exp(log_odds + special.gammaln(concentration) - special.gammaln(concentration + total))
    return 1 / np.maximum(1, odds)


def split():
    rules = {"prior 10": {10: 1.0}, "prior 100": {100: 1.0}, "prior 1000": {1_000: 1.0}, "prior 10000": {10_000: 1.0},
             "equal shares": EQUAL, "shipped": PRIORS}
    print("Sample ratio check: alarms in % of tests and the median look of the alarm, at level 1%")
    print("columns:", ", ".join(rules), "and a chi-squared test at 0.1% repeated at every look")
    for label, weights, real, planned, days in (
        ("correct", [1, 1], [1, 1], 300, 30), ("correct", [1, 1], [1, 1], 3_000, 300),
        ("correct", [1, 1], [1, 1], 10_000, 30), ("correct", [1, 1], [1, 1], 1_000_000, 300),
        ("correct", [9, 1], [9, 1], 100_000, 300), ("correct", [99, 1], [99, 1], 30_000, 300),
        ("correct", [1, 1, 1, 1], [1, 1, 1, 1], 100_000, 300),
        ("variant keeps 50%", [1, 1], [1, 0.5], 150, 15), ("variant keeps 50%", [1, 1], [1, 0.5], 300, 30),
        ("variant keeps 70%", [1, 1], [1, 0.7], 600, 30), ("variant keeps 70%", [1, 1], [1, 0.7], 1_000, 30),
        ("variant keeps 80%", [1, 1], [1, 0.8], 1_500, 30), ("variant keeps 90%", [1, 1], [1, 0.9], 6_000, 30),
        ("small one keeps 50%", [9, 1], [9, 0.5], 600, 30), ("one of four keeps 50%", [1, 1, 1, 1], [1, 1, 1, 0.5], 400, 20),
        ("51/49", [1, 1], [51, 49], 100_000, 30), ("52/48", [1, 1], [52, 48], 20_000, 30),
        ("50.5/49.5", [1, 1], [50.5, 49.5], 300_000, 30), ("91/9", [9, 1], [91, 9], 50_000, 30),
        ("one of four loses 6%", [1, 1, 1, 1], [1, 1, 1, 0.94], 100_000, 30),
    ):
        shares = np.array(weights, float) / sum(weights)
        _, inc = visitors(real, planned, days, 10_000 if days <= 30 else 4_000)
        counts = inc.cumsum(1)
        expected = shares * counts.sum(-1, keepdims=True)
        alarms = [split_p(counts, shares, priors) <= 0.01 for priors in rules.values()]
        alarms.append(stats.chi2.sf(((counts - expected) ** 2 / expected).sum(-1), len(weights) - 1) < 0.001)
        cells = [f"{100 * a.any(1).mean():6.2f} @{np.median(a.argmax(1)[a.any(1)]) + 1 if a.any() else 0:3.0f}" for a in alarms]
        print(f"{'/'.join(map(str, weights)):8} {label:21} {planned:8} in {days:3} looks  {'  '.join(cells)}", flush=True)


def sensitivity():
    """No noise: one variant keeps a part of its participants, the counts are the expected ones."""
    totals = np.unique(np.round(np.geomspace(2, 5e7, 40_000)))
    single = [10 ** (e / 10) for e in range(61)]
    print("Sample ratio check: participants of the whole test from which the alarm is raised, expected counts without noise")
    print("columns: one prior of 1000 (before), shipped, equal shares, the best single prior for this very loss and its")
    print("weight, a test that knows the true split (likelihood ratio above 100), one chi-squared look at 0.1%")
    for label, weights, loser in (("1/1, the variant", [1, 1], 1), ("9/1, the small one", [9, 1], 1),
                                  ("9/1, the large one", [9, 1], 0), ("1/1/1/1, one of four", [1, 1, 1, 1], 3)):
        shares = np.array(weights, float) / sum(weights)
        for kept in (0.5, 0.6, 0.7, 0.8, 0.9, 0.95, 0.98, 0.99):
            real = shares.copy()
            real[loser] *= kept
            counts = np.round(totals[:, None] * real)
            n = counts.sum(-1)
            first = lambda alarm: int(n[alarm.argmax()]) if alarm.any() else 0
            cells = [first(split_p(counts, shares, priors) <= 0.01) for priors in ({1_000: 1.0}, PRIORS, EQUAL)]
            best = min((first(split_p(counts, shares, {c: 1.0}) <= 0.01), round(c)) for c in single)
            truth = real / real.sum()
            oracle = math.ceil(math.log(100) / float((truth * np.log(truth / shares)).sum()))
            expected = shares * n[:, None]
            chi = first(stats.chi2.sf(((counts - expected) ** 2 / expected).sum(-1), len(weights) - 1) < 0.001)
            print(f"{label:21} keeps {kept:4.0%}  {cells[0]:9} {cells[1]:9} {cells[2]:9}  {best[0]:9} ({best[1]:6})  {oracle:9} {chi:9}",
                  flush=True)


def replay():
    """Random looks at random tests with the decisions of this script, for the PHP code to repeat."""
    tests = []
    names = {(True, False): "better_than_control", (False, True): "worse_than_control", (False, False): "no_decision_yet"}
    for index in range(120):
        weights = [[1, 1], [9, 1], [1, 9], [1, 1, 1], [2, 1, 1]][index % 5]
        money = index % 2 == 1
        planned = int(rng.integers(2_000, 60_000))
        lift = rng.choice([-0.6, 0.0, 0.3, 1.0])
        real = np.array(weights, float) * (rng.uniform(0.85, 1, len(weights)) if index % 6 == 0 else 1)
        _, inc = visitors(real.tolist(), planned, 14, 1, 18)
        shares = np.array(weights, float) / sum(weights)
        buyers = np.full(len(weights), 0.04)
        buyers[1] *= 1 + lift
        looks = shop(inc, buyers, 1.0, 1000)[0] if money else convert(inc, buyers)
        if money:
            looks.y, looks.yy = np.round(looks.y), np.round(looks.yy)
            looks.xy = looks.y
        alpha = ALPHA / (len(weights) - 1)
        ratio = split_p(looks.n[0], shares)
        rows = []
        for day in range(0, 18, 3):
            row = dict(participants=looks.n[0, day].astype(int).tolist(), sums=looks.y[0, day].astype(int).tolist(),
                       squares=looks.yy[0, day].tolist(), splitPValue=float(ratio[day]), decisions=[])
            for k in range(1, len(weights)):
                _, lower, upper = (float(v[0, day]) for v in looks.interval(k, shares, planned, alpha))
                enough = looks.events(k)[0, day] >= MINIMUM
                if ratio[day] <= 0.01:
                    decision = dict(outcome="sample_ratio_mismatch", lower=None, upper=None)
                elif not enough:
                    decision = dict(outcome="no_decision_yet", lower=None, upper=None)
                else:
                    decision = dict(outcome=names[lower > 0, upper < 0], lower=lower, upper=upper)
                row["decisions"].append(decision)
            rows.append(row)
        tests.append(dict(metric="revenue" if money else "conversion", weights=weights, planned=planned, looks=rows))
    path = pathlib.Path(__file__).parent.parent / "fixtures" / "looks.json"
    path.write_text(json.dumps(dict(tests=tests), separators=(",", ":")) + "\n")
    outcomes = [d["outcome"] for t in tests for r in t["looks"] for d in r["decisions"]]
    print("written", path.stat().st_size, "bytes", {o: outcomes.count(o) for o in sorted(set(outcomes))})


if __name__ == "__main__":
    sections = dict(conversion=conversion, revenue=revenue, minimum=minimum, shapes=shapes, cap=cap, power=power, late=late,
                    split=split, sensitivity=sensitivity, replay=replay, **{"order-value": order_value})
    if len(sys.argv) != 2 or sys.argv[1] not in sections:
        sys.exit(__doc__)
    started = time.time()
    sections[sys.argv[1]]()
    print(f"{time.time() - started:.0f} s")
