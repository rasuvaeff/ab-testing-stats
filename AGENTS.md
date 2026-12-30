# AGENTS.md — ab-testing-stats

Guidance for AI agents working on this package. Read before changing code.

## What this is

The verdict of an A/B test from aggregated numbers, namespace `Rasuvaeff\AbTesting\Stats`. `TestPlan` fixes
everything before the start, `TestAnalysis` is one look at the data, `Report` is the result of one metric.
No runtime dependencies, no input or output, no knowledge of the sibling `ab-testing*` packages.

`Math/` is internal. Formulas, sources and measured error rates are in `docs/method.md`, the study of existing
libraries is in `docs/prior-art.md`.

## Golden rules

1. **Verification is mandatory.** Never claim "done" without a fresh green
   `composer build`. "Should work" does not count.
2. **No suppressions.** No `@psalm-suppress`, no baseline. Fix the root cause.
3. **Never change a formula, a constant or a threshold without a new measurement.** Run the affected sections of
   `tools/simulate.py`, regenerate the fixtures, update the numbers in `docs/method.md`. Never regenerate a fixture
   to make a red test green: find out which side is wrong first.
4. **Preserve the public contract.** Update README + tests with any API change.

## Commands

No PHP/Composer on the host — run in Docker via the `composer:2` image.

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer psalm
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Or with Make:

```bash
make build
make cs-fix
make psalm
make test
make test-coverage
make mutation
make release-check
```

`composer.lock` is gitignored (library).
`make test-coverage` and `make mutation` bootstrap `pcov` inside the
`composer:2` container because the base image has no coverage driver.

## Invariants & gotchas

- **A verdict needs all of it:** the split passed, the caller reported no data problem, 30 effective events in the
  smaller group, a deciding metric, an interval without zero. Anything missing gives `NoDecisionYet` or
  `SampleRatioMismatch`, and an interval that cannot be vouched for is `null`, not a number with a warning.
- **`DifferenceVariance` and the minimum of 30 events are not from the paper.** They exist because of small groups.
  Without them tests at 90/10 exceed the declared level (`docs/method.md`).
- **The tuning uses the planned size only.** Taking it from the data voids the guarantee.
- **The priors of the sample ratio check and their shares are constants.** Chosen by the data, they void the bound.
  After a change run `split`, `sensitivity` and `replay` of `tools/simulate.py` and `fixtures/reference.py`: every
  prior must decide at least one reference case, or its weight is not tested.
- **Wording:** "better than control", never "winner" or "the best variant"; "the effect was not found", never "the
  variants are equal".
- **Gross revenue, refund rate and average order value never decide.** `RevenueSummary` has no outcome on purpose.
- `tools/simulate.py` holds a second implementation of the rule. Change both, then run its `replay` section;
  `ReplayTest` compares them.
- `SimulationTest` and `ReplayTest` are `#[CoversNothing]`, otherwise Infection runs them for every mutant.
- Surviving mutants are mostly `CastFloat`: Psalm requires the casts, at run time they change nothing.
- Code: `declare(strict_types=1)`, `final readonly class`, `#[\Override]`,
  explicit types.
- `examples/` is part of the public contract: keep scripts runnable and update
  `examples/README.md` when example usage changes.
- **CI workflows are SHA-pinned.** Every `uses:` in `.github/workflows/*.yml`
  references a 40-char commit SHA with a `# vN` trailing comment
  (e.g. `actions/checkout@<sha> # v4`). Never revert to floating `@vN` tags.
  Updates go through Dependabot, which bumps the SHA and preserves the comment.
  Workflows also carry `permissions: { contents: read }` at workflow level and
  `persist-credentials: false` on every `actions/checkout` step. Verify with
  `zizmor --persona=auditor .github/` — must report no `unpinned-uses`,
  `excessive-permissions`, or `artipacked` findings.

## When you finish

- Update `README.md` **and `README.ru.md`** in the same commit (and `llms.txt`, the skill in `resources/skills/` and
  `examples/` if usage changed); update `CHANGELOG.md` when releasing.
- Re-run `composer build`; if the change affects the public API or release
  process, also run `make release-check`. Paste the output.
