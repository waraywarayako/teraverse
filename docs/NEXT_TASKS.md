# NEXT_TASKS

## Highest priority — continue Milestone A and B from the verified starter ledger

1. Finish market readiness before player order routes: add related-account/circular-trade controls, product price/velocity limits, open-order storage reservation and broader lock-order stress tests. One MySQL two-process test now covers cancellation racing with a fill; other market races remain to verify. A shared per-player wheat ceiling is enforced on all current stock credits, but there is no warehouse/plot storage model. Wheat comes from the finite depot or early timed jobs without plot, equipment, input-material or weather checks.
2. Verify Redis locally and add automatic due-job settlement, offline reports, land/lease/equipment and production inputs/capacity. Extend starter-only reservations to other origin classes without converting ineligible TG into eligible funds. Add durable event audits, versioned rule approval and role authorization. Keep the Node aggregate sandbox as a design reference until a tested migration exists. Add a first-party browser session/CSRF flow before any production-facing UI.

## Continue Milestone B after that foundation

3. Expand DEBS from one aggregate monthly adjustment to 15-minute intervals, distinct SOE inventory/orders/contracts, and transparent operating budget reports. Preserve the existing configurable cooldown and activation/deactivation buffers. Add season/worker risk and benchmarked stress presets (downtime, duplicate delivery, abuse, chargebacks/provider outage).
4. Extend baseline comparison with saved versioned rules, admin approval/audit flow, richer monthly trends, cash coverage and 7/30/90-day estimates. Keep simulation snapshots anonymized and never import real wallets.
5. Start Milestone C's playable client after the authoritative market safeguards above: expandable 2D map, starter lease/plot, industry selection, visible worker animation, equipment/input-aware production and an inventory/market UI. Backend timed jobs and inventory exist, but no playable world is present yet.

## Repository handoff

- `main` tracks `origin/main` at the owner-provided GitHub repository. Verify status and remote history before future pushes; keep work serial on this shared branch or use separate reviewed branches. No force push or deployment is authorized. Local WAMP MySQL has an isolated `terraverse_codex_test` database for tests; never point tests at live data.

Milestone C (playable world) remains unstarted. Real payments and withdrawals remain disabled pending explicit approval and documented review.
