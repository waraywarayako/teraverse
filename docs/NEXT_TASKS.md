# NEXT_TASKS

## Highest priority — continue Milestone A and B from the verified starter ledger

1. Add server-authoritative inventory, buy/sell orders and settled fills to Laravel, using reviewed migrations and one atomic transaction for reservation, inventory transfer and zero-sum TG postings. Add duplicate-request, rollback, self-trade and concurrent MySQL tests before exposing a player market. Maintain starter-origin restrictions and zero reward eligibility. The current ledger covers capped starter issuance and read-only statements only.
2. Verify MySQL and Redis locally; test migration and transaction behavior on MySQL. Add explicit reservation accounts and durable audit history. Keep the working Node aggregate sandbox as a design reference until a tested migration exists. Add a first-party browser session/CSRF flow and role authorization before any production-facing UI/API.

## Continue Milestone B after that foundation

3. Expand DEBS from one aggregate monthly adjustment to 15-minute intervals, distinct SOE inventory/orders/contracts, and transparent operating budget reports. Preserve the existing configurable cooldown and activation/deactivation buffers. Add season/worker risk and benchmarked stress presets (downtime, duplicate delivery, abuse, chargebacks/provider outage).
4. Extend baseline comparison with saved versioned rules, admin approval/audit flow, richer monthly trends, cash coverage and 7/30/90-day estimates. Keep simulation snapshots anonymized and never import real wallets.
5. Start Milestone C only after an authoritative order/production slice is verified: expandable 2D map, starter lease, industry selection, timed worker task, production and inventory, and a persisted core loop. No playable world is present yet.

## Repository handoff

- `main` tracks `origin/main` at the owner-provided GitHub repository. Verify status and remote history before future pushes; keep work serial on this shared branch or use separate reviewed branches. No force push or deployment is authorized.

Milestone C (playable world) remains unstarted. Real payments and withdrawals remain disabled pending explicit approval and documented review.
