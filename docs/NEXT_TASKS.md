# NEXT_TASKS

## Highest priority — finish Milestone A

1. Validate project-local installation of the preferred TypeScript toolchain and Laravel/MySQL support, then add typed API/simulation contracts and a real server authentication foundation. Keep the existing working Node sandbox as a verified reference until a tested migration exists. Do not expose the loopback dashboard as a production admin API.
2. Turn the database proposal in `DATABASE.md` into reviewed migrations with transaction/idempotency tests, separate origin classes, explicit reservation accounts, and durable audit history. Add local setup scripts and example config without secrets.

## Continue Milestone B after that foundation

3. Connect production-grade market order settlement, inventory reservation and TG postings in one atomic server transaction. Test concurrent duplicate requests, rollback and self/circular trading protections.
4. Expand DEBS from one aggregate monthly adjustment to time intervals, cooldown/hysteresis, distinct SOE inventory/orders and transparent operating budget reports. Add season/worker risk and benchmarked stress presets (downtime, duplicate delivery, abuse, revenue decline, chargebacks/provider outage).
5. Add scenario comparison, saved versioned rules and admin approval/audit flow; extend the dashboard with full monthly trends, cash coverage and CSV comparison. Keep simulation snapshots anonymized and never import real wallets.

Milestone C (playable world) remains unstarted. Real payments and withdrawals remain disabled pending explicit approval and documented review.
