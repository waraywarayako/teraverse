# NEXT_TASKS

## Owner test available now

- Delivery order: finish the server-backed browser game first. Desktop/mobile packaging follows the playable web vertical slice; the current Node dashboard is an aggregate economy sandbox, not that game.
- Open the local [Economic Simulation Sandbox](http://127.0.0.1:4173/) while the Node process is running. Select 100 simulated players, one month and `Baseline`, then click `Run and compare`. Try `Demand spike` with the same seed and inspect baseline deltas; use the JSON/CSV export buttons. This is the aggregate economy tool, not a playable 2D game.
- The local Laravel API health URL is `http://127.0.0.1:8000/up`; authenticated production/wallet testing currently needs an API client and test account. A live unauthenticated request to `/api/production/state` returned 401 after the guest redirect fix. Build a safe first-party test flow only after browser session/CSRF design.

## Highest priority — continue Milestone A and B from the verified starter ledger

The latest full isolated MySQL suite passed after the wheat calibration report (65 tests, 799 assertions); SQLite passed 57 tests with 8 MySQL-only skips (721 assertions). Rerun against the isolated `terraverse_codex_test` database after subsequent backend changes; never point tests at player data.

1. Finish market readiness before player order routes: design approved management and automatic detection for related-account/circular trades, extend the first wheat-specific recipe/settled-history calibration with actual land, labor, inputs, equipment and demand, extend the reviewed recommendation and appeal flow into reviewed production administrator bootstrap, governed enforcement and release, and add broader lock-order stress and API authorization/rate limits. Internal pair blocks prevent matching recorded accounts; published 1–200 TG/unit and 1,000-unit order bounds, a 100-order rolling-hour limit and storage reservations are implemented and tested. This does not detect undisclosed linked accounts or multi-account trading rings. There is still no warehouse/plot storage model. Wheat comes from the finite depot or early timed jobs without plot, equipment, input-material or weather checks.

   The repeatable `npm run calibrate:market` proxy check found 1,008 agriculture observations at 5–49 TG, all within the current wheat band; this does not approve the band. `php artisan market:calibrate-wheat --days=30` now compares the current starter wheat batch charge with depot and actual settled-fill prices, but omits most real production costs and buyer demand. The operator monitor reports the highest-volume 20 signals; an hourly scheduled scan can persist all flagged pairs as cases while a scheduler runs. Reasoned dismissal, fill drill-down, two-distinct-reviewer proposal decisions with a separate approver permission, account-scoped notices and independent appeal verdicts with a separate decision role are implemented. Approval does not block trades. Bootstrap and operate the two-admin role API under a reviewed procedure, then add notice delivery and governed enforcement/release before any account action; benchmark the scan and drill-down at target volume.
   Production bootstrap remains unimplemented: define how two trusted administrators are identity-verified and provisioned, how their access is recovered or revoked, and how role/audit events are reviewed before enabling live role changes. The local-only console command is for development, not that bootstrap.

   `market:monitor-wheat-rings --days=7 --limit=20` reports read-only three-account cycle candidates with two settled fills per edge. One rollback-only isolated MySQL sample of 30,000 synthetic fills took 1,560.15 ms and materialized/sorted the edge aggregate. A second 60,000-fill sample (half outside the window) still full-scanned the fills with or without an experimental product/date index, so that unhelpful index was removed. Choose a target workload and repeat benchmark/optimization there; measure legitimate supply-chain false positives and decide how to store/review evidence before any scheduled scan or account action. Hidden related accounts remain undetected.

2. Verify Redis locally, operate and monitor a persistent Laravel schedule runner, and add offline reports, land/lease/equipment and production inputs/capacity. The registered minute-based command now settles due wheat jobs and defers full-stock jobs for five minutes, but no scheduler process or Redis queue is deployed. Extend starter-only reservations to other origin classes without converting ineligible TG into eligible funds. Add durable event audits, versioned rule approval and role authorization. Keep the Node aggregate sandbox as a design reference until a tested migration exists. Add a first-party browser session/CSRF flow before any production-facing UI.

## Continue Milestone B after that foundation

3. Expand DEBS from one aggregate monthly adjustment to 15-minute intervals, distinct SOE inventory/orders/contracts, and transparent operating budget reports. Preserve the existing configurable cooldown and activation/deactivation buffers. Add season/worker risk and benchmarked stress presets (downtime, duplicate delivery, abuse, chargebacks/provider outage).
4. Extend baseline comparison with saved versioned rules, admin approval/audit flow, richer monthly trends, cash coverage and 7/30/90-day estimates. Keep simulation snapshots anonymized and never import real wallets.
5. Start Milestone C's playable client after the authoritative market safeguards above: expandable 2D map, starter lease/plot, industry selection, visible worker animation, equipment/input-aware production and an inventory/market UI. Backend timed jobs and inventory exist, but no playable world is present yet.

## Repository handoff

- `main` tracks `origin/main` at the owner-provided GitHub repository. Verify status and remote history before future pushes; keep work serial on this shared branch or use separate reviewed branches. No force push or deployment is authorized. Local WAMP MySQL has an isolated `terraverse_codex_test` database for tests; never point tests at live data.

Milestone C (playable world) remains unstarted. Real payments and withdrawals remain disabled pending explicit approval and documented review.
