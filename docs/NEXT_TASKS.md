# NEXT_TASKS

## Highest priority — continue Milestone A and B from the verified starter ledger

1. Finish market readiness before player order routes: test process restart recovery and lock ordering under concurrent cancellation/fills, add related-account/circular-trade controls and a genuine production path for wheat. An authenticated finite NPC wheat depot now supplies stock, but player-to-player orders remain internal. Current MySQL tests cover two buyers competing for one unit and concurrent replay of market/depot requests; SQLite covers sequential rollback, self-trade and partial fills.
2. Verify Redis locally and add worker/production/inventory lifecycle. Extend starter-only reservations to other origin classes without converting ineligible TG into eligible funds. Add durable event audits, versioned rule approval and role authorization. Keep the Node aggregate sandbox as a design reference until a tested migration exists. Add a first-party browser session/CSRF flow before any production-facing UI.

## Continue Milestone B after that foundation

3. Expand DEBS from one aggregate monthly adjustment to 15-minute intervals, distinct SOE inventory/orders/contracts, and transparent operating budget reports. Preserve the existing configurable cooldown and activation/deactivation buffers. Add season/worker risk and benchmarked stress presets (downtime, duplicate delivery, abuse, chargebacks/provider outage).
4. Extend baseline comparison with saved versioned rules, admin approval/audit flow, richer monthly trends, cash coverage and 7/30/90-day estimates. Keep simulation snapshots anonymized and never import real wallets.
5. Start Milestone C only after an authoritative order/production slice is verified: expandable 2D map, starter lease, industry selection, timed worker task, production and inventory, and a persisted core loop. No playable world is present yet.

## Repository handoff

- `main` tracks `origin/main` at the owner-provided GitHub repository. Verify status and remote history before future pushes; keep work serial on this shared branch or use separate reviewed branches. No force push or deployment is authorized. Local WAMP MySQL has an isolated `terraverse_codex_test` database for tests; never point tests at live data.

Milestone C (playable world) remains unstarted. Real payments and withdrawals remain disabled pending explicit approval and documented review.
