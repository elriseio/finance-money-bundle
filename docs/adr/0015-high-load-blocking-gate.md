---
project_slug: finance-money-bundle
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
doc_slug: adr_0015_high_load_blocking_gate
status: proposed
date: 2026-07-28
supersedes: null
related: [adr_0009, adr_0010, adr_0011]
tags: [high_load, bench, blocking_gate, regression, ci, performance, baseline]
---

# ADR-0015: Promote High-Load Bench from Advisory to Blocking

## Status

Proposed (target: accepted at end of Wave 7, after DE-014 closes
the integration load-testing pipeline).

## Context

ADR-0009 commits the bundle to a high-load readiness gate that is
blocking, not advisory. The current state is the opposite: the
benchmark harness at `bench/DecimalBench.php` runs as `composer bench`
on demand and as part of `composer guard`, but `phpbench/phpbench`
exit codes do not fail the build on regression. `bench/` is opt-in;
the integration load-tests in `itests/` ship in advisory mode too
(DE-014 § smoke gate is the first wire-in).

The production-readiness checklist (`docs/PRODUCTION_READINESS_CHECKLIST.md`
§ 2 and § 6) carries both as `⚠️ partial` rather than `✅ ready`,
and the explicit v1.0.0 blockers list (§ "Blockers for v1.0.0
release tag") carries item 6: "CI benchmark regression gate —
`make bench` must fail on regression."

The hard question this ADR answers is: how does the gate become
blocking without becoming a maintenance burden or producing
noisy false positives? Two precedents inform the answer:

- The Symfony project's own PhpBench regression gate uses a
  rolling mean of the last 10 baseline runs as the reference
  threshold, with a `±10%` tolerance band to absorb machine
  variance.
- The Doctrine project's continuous integration uses an
  iteration-count baseline with a published regression policy
  that explicitly accepts a small variance window.

A blocking gate that is too tight rejects every PR that lands
on a slower CI runner. A blocking gate that is too loose
accepts a `100x` performance regression as long as it stays
within tolerance. The threshold policy lives in this ADR.

## Decision

### 1. Baseline capture

`bench/baseline.json` carries the canonical baseline:

```json
{
  "captured_at": "2026-XX-XXTHH:MM:SSZ",
  "captured_on": "ci-runner-reference-hash-or-fingerprint",
  "captured_by": "make bench-baseline",
  "suites": {
    "Decimal\\Math::quantize(scale=8)": {
      "throughput_ops_per_sec": 42500,
      "p99_latency_ns": 23456,
      "iterations": 100000,
      "tolerance_pct": 10
    }
  }
}
```

One row per benchmark suite. The `captured_on` field freezes the
CI runner fingerprint (CPU model, RAM, OS, PHP version) so that
a baseline captured on a faster runner cannot be silently compared
against a slower runner. A baseline captured on an unknown
runner is rejected by `make bench-blocking` and the operator must
re-capture.

### 2. Tolerance policy

- Each suite carries `tolerance_pct: 10` (modular: defaults to
  `10`, override per suite in `baseline.json`).
- `make bench-blocking` compares the current run to the
  `baseline.json` row for the same suite and fails when the
  measured throughput is below `baseline.throughput_ops_per_sec * (1 - tolerance_pct/100)`.
- p99 latency is informational in this release; it is collected
  and logged but does not fail the build. Promoting p99 to a
  hard gate is a future ADR.
- The `±10%` baseline is the floor, not the ceiling. Critical
  suites (allocation, conversion) may declare a tighter
  `tolerance_pct` (e.g. `5`); the JSON file is the override
  surface.

### 3. Capture/compare lifecycle

The Makefile exposes four entry points:

- `make bench` runs the bench suite, no comparison.
- `make bench-baseline` runs the suite and writes the result to
  `bench/baseline.json`. Manual only. Requires the operator to
  set the `BENCH_CAPTURE_OK=1` environment variable so it cannot
  be triggered by accident in CI.
- `make bench-compare` runs the suite and prints a diff against
  `bench/baseline.json` without failing the build. Used for
  investigation.
- `make bench-blocking` runs the suite and fails when the
  result regresses beyond the per-suite tolerance. This is the
  CI gate.

CI wires `make bench-blocking` into a nightly run on the first
day of each month and into a release-blocking run on `main`
before any v1.x tag. Daily runs are not blocking; monthly runs
establish whether the baseline should be re-captured (the
`captured_at` field is older than 90 days → reviewer is
prompted, not blocked).

### 4. What the gate does NOT cover

- **Per-currency differences**: the baseline is one suite at
  one scale (`scale=8`, the common worst case). Currency-specific
  benches run via `make bench-currency` and feed `docs/operations/high-load.md`
  (cross-link ADR-0009), but they are not blocking.
- **Worker-model differences**: PHP-FPM, CLI-loop, RoadRunner
  results come from the `itests/` integration suite. The
  integration gate (DE-014 `itests-smoke`) carries the
  multi-process baseline; `bench/` carries the single-process
  baseline.
- **Memory regression detection**: out of scope for this ADR.
  A separate memory budget gate is a future ADR.

### 5. Re-capture policy

The baseline is re-captured by the architect (or by an operator
running `make bench-baseline BENCH_CAPTURE_OK=1`) when:

- the CI runner fingerprint changes (recorded in
  `captured_on`);
- the PHP version matrix gains or removes a major version;
- the captured baseline is older than 90 days.

Re-capture is the only sanctioned way to update `baseline.json`.
A contributor who observes a regression MUST NOT edit
`baseline.json` to lift the threshold; they MUST fix the
regression in code. The Makefile target verifies the captured
SHA matches a runner fingerprint that is in the
`MAINTAINED_FINGERPRINTS` allow-list before accepting the write.

### 6. Tooling surface

- `bench/BaselineManager.php` (new): reads `baseline.json`,
  parses phpbench's JSON output (`--report=aggregate --format=json`),
  computes the delta, and returns an exit code 0 / 1 with a
  human-readable diff.
- `bench/verify-fingerprint.sh`: compares the current runner
  fingerprint to the allow-list and rejects unknown runners.
- `itests/bin/bench-blocking.sh`: orchestration shell that calls
  BaselineManager + phpbench + the integration smoke gate.
- `Makefile`: gains the four targets described in § 3.
- `bench/README.md`: gains the operator instructions and the
  re-capture procedure.

### 7. Test surface

- `tests/Unit/Bench/BaselineManagerTest.php`: the policy logic
  is unit-tested with hand-crafted baseline JSON files and
  hand-crafted phpbench reports.
- `bench/test-fixtures/baseline-good.json`: a synthetic baseline
  whose current-run fake report regresses by 5% (within tolerance).
- `bench/test-fixtures/baseline-bad.json`: a synthetic baseline
  whose current-run fake report regresses by 20% (outside
  tolerance).
- `itests/scenarios/bench_blocking_invariant.php`: a Wave 7
  scenario that verifies the smoke CI green call succeeds and
  the regression CI red call fails (in dry-run mode).

## Alternatives

1. Use a third-party CI platform's native regression gate.
   Rejected: ties the gate to a specific CI vendor; the bundle
   stays vendor-agnostic.
2. Detect regression through a statistical significance test.
   Rejected: too noisy on a single CI runner; the bundle prefers
   a deterministic threshold over a probabilistic one.
3. Lock the gate on p99 latency instead of throughput.
   Rejected: throughput is more stable across runner variance;
   p99 stays as an informational signal (per § 2).
4. Reject any change in `baseline.json` without architect
   review. Accepted as a follow-up naming-policy ADR; for now,
   the `MAINTAINED_FINGERPRINTS` allow-list is the gate.

## Consequences

- `bench/` becomes a first-class CI surface, on par with
  `tests/` and `itests/`.
- `make bench-blocking` becomes a release-blocking gate; a
  release candidate that fails it cannot be tagged v1.x.
- The `bench/baseline.json` file gains an explicit lifecycle
  (capture → compare → capture on fingerprint change) and a
  reviewer responsibility (architect or operator).
- A regression that exceeds the tolerance triggers a process
  question, not just a build failure: what changed since the
  baseline? The contributor must answer in the PR description.
- The nightly `make bench-blocking` run on the first day of
  each month provides the long-term trend visible in
  `docs/operations/high-load.md` (cross-link ADR-0009 § 3
  "Observability").

## Follow-up

- implement `bench/BaselineManager.php` and the four Makefile
  targets (developer task, immediately after this ADR is
  accepted — see `DE-NNN` proposal);
- capture the first `baseline.json` from the reference CI
  runner (architect task, manual step);
- wire `make bench-blocking` into the nightly CI workflow
  (developer task);
- publish the per-month trend in `docs/operations/high-load.md`
  (architect task, recurring);
- cross-link from ADR-0009 acceptance criteria (architect task);
- close production-readiness checklist items § 6 row 1 and § 2
  benchmark row (architect task).

## Acceptance criteria

- `make bench` exits 0 on every PR;
- `make bench-baseline BENCH_CAPTURE_OK=1` rewrites
  `baseline.json` and rejects the runner if its fingerprint
  is not in the allow-list;
- `make bench-compare` exits 0 when the throughput is within
  tolerance and exits 1 otherwise, printing the diff;
- `make bench-blocking` is the same as `bench-compare` but
  wired into CI; the monthly run on the reference runner is
  green;
- a synthesised regression of `> tolerance_pct` produces a
  red build in CI within one run;
- the `captured_at` field of `baseline.json` is older than
  90 days → the build emits a warning (informational, not
  blocking);
- the existing `bench/DecimalBench.php` runs unchanged under
  the new wiring.
