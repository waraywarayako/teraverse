# NEXT_TASKS

## Highest priority — finish Milestone A

1. Validate project-local installation of the preferred TypeScript toolchain and Laravel/MySQL support, then add typed API/simulation contracts and a real server authentication foundation. Keep the existing working Node sandbox as a verified reference until a tested migration exists. Do not expose the loopback dashboard as a production admin API.
2. Turn the database proposal in `DATABASE.md` into reviewed migrations with transaction/idempotency tests, separate origin classes, explicit reservation accounts, and durable audit history. Add local setup scripts and example config without secrets.

## Continue Milestone B after that foundation

3. Connect production-grade market order settlement, inventory reservation and TG postings in one atomic server transaction. Test concurrent duplicate requests, rollback and self/circular trading protections.
4. Expand DEBS from one aggregate monthly adjustment to 15-minute intervals, distinct SOE inventory/orders/contracts, and transparent operating budget reports. The monthly planner already has configurable cooldown and activation/deactivation buffers; preserve those semantics. Add season/worker risk and benchmarked stress presets (downtime, duplicate delivery, abuse, chargebacks/provider outage).
5. Extend the new baseline comparison with saved versioned rules, admin approval/audit flow, richer monthly trends, cash coverage and 7/30/90-day estimates. Keep simulation snapshots anonymized and never import real wallets.

## Repository handoff

- Retry the owner-authorized `git push -u origin main` after Git Credential Manager device sign-in for an account with write access. The remote `main` branch was absent at the last check; do not force push if its history changes. Confirm the remote head matches local before reporting success. The existing `waraikobuot` credential returned HTTP 403.

Milestone C (playable world) remains unstarted. Real payments and withdrawals remain disabled pending explicit approval and documented review.
