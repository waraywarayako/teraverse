# KNOWN_ISSUES

- Milestone A is incomplete: no typed compiler, persistent database, authentication, migration, reproducible full-stack install, or production server. MySQL exists under WAMP but its CLI is not on PATH; Redis CLI/server is unavailable on PATH. No iOS tooling validation was performed.
- Milestone B is incomplete: scenario engine uses eight aggregate cohorts, one step per month, and a single finite NPC buyer per industry. It lacks individual business wealth distribution, durable ledger, concurrent DB transactions, worker/production jobs, logistics, seasonality, granular market timing, SOE settled orders, cooldown/hysteresis, and the full stress matrix/digital twin.
- Current ROR omits salaries, rent, unpaid taxes, supplier liabilities, utilities and transport because no contracts/business state exist. Income tax is an evenly distributed cohort estimate. No production eligibility rule exists; it is zero by default.
- No browser visual test, low-end frame-rate/payload benchmark, desktop/mobile package, or public deployment test has run. The in-process HTTP test passed, but a separate tool shell could not reach `npm run sandbox` on loopback; recheck in a normal local browser environment.
- Economic calibration, reward feasibility, platform compliance and legal/financial reviews remain unvalidated. Real payments/withdrawals must stay disabled.
