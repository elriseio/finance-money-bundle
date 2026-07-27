# itests/reports/

Per-run JSON artifacts produced by the `itests/` integration
load-testing pipeline. Every artifact is the canonical JSON
envelope contract from ADR-0011 § Decision, property 6
(`{envelope_version, run_id, scenario, worker_model, started_at,
finished_at, duration_s, ops_per_sec, peak_rss_bytes,
latency_p50_ms, latency_p95_ms, latency_p99_ms, errors,
scenario_result: {…}, memory_growth_bytes, gc_runs}`).

This directory is operator-local: `itests/reports/*.json` is
listed in `.gitignore`. Only the `.gitkeep` and this `README.md`
are tracked. Shipped in DE-008; populated by DE-009..DE-013.