# Changelog

## Unreleased — limit for signed-in reads

- Profile, wallet statement, market rules, supply, production state and starter plot API reads now share one limit of 60 requests per minute per player. They had no limit before. All other limits are unchanged.

## Unreleased — separate request limits

- Each kind of request now has its own rate-limit counter, so reading lists no longer uses up a player's or reviewer's action limit. Every published per-minute limit is unchanged. `/play` and the API still share a counter for the same kind of action, including sign-in attempts.

## Unreleased — worker wages earned

- A finished wheat job now credits its recorded labor share (3 TG by default) to the worker who did it. `/play`, the production API and the calibration report show wages earned. Wages cannot be spent yet, and job totals stay 50 TG, or 45 TG with an owned seed. Wage postings use `worker-wage-1`.

## Unreleased — optional automatic hoe repair

- Players can turn automatic repair on or off in `/play` or through the API; it is off by default. When it is on, starting a job with a worn hand hoe repairs the hoe from its set-aside upkeep in the same transaction. Job totals stay 50 TG, or 45 TG with an owned seed, and there is no extra charge. Repairs now use `starter-tool-2`.

## Unreleased — hand-hoe wear and prepaid repair

- A starter hand hoe now wears out after 20 wheat jobs (configurable) and pauses new jobs for that worker until it is repaired. Each job's existing 2 TG upkeep is set aside for the hoe it used; an explicit repair spends that amount from the upkeep account and charges the player nothing. Job totals stay 50 TG, or 45 TG with an owned seed. The API, `/play` and the calibration report show wear, set-aside upkeep and repairs. New jobs use `wheat-production-5`; repairs use `starter-tool-1`.
- Fixed `/play` returning "Too Many Requests" for player actions while the page was simply open: world-view polling now has its own rate-limit counter.

## Unreleased — versioned wheat tool and labor expenses

- New wheat jobs (`wheat-production-4`, expense rules `wheat-expense-1`) split the unchanged 45 TG operations charge into explicit zero-sum postings: 2 TG hand-hoe upkeep, 3 TG worker labor and 40 TG general operations, each to its own system account. The total stays 50 TG (direct depot seed) or 45 TG (owned seed). Each job records its tool/labor amounts and expense version; each hand hoe records a measured use count, backfilled from earlier jobs. The API, local `/play` tester and read-only calibration report show the split and recorded totals. These are provisional simulated allocations, not measured costs; no tool wear, wage contract, payment or withdrawal is added.

## Unreleased — observed paid-rent wheat activity

- The read-only wheat calibration report now aggregates up to 500 recently completed paid starter-land terms and the wheat jobs actually started on their plots during those terms. It reports paid rent, job count and per-term/per-job ratios without exposing players or treating the sample as a pricing rule. Added date/plot indexes for the bounded lookup.

## Unreleased — auditable wheat cost scenarios

- Expanded the read-only wheat calibration command with the current starter land rent term and optional per-batch tool and labor assumptions. It reports a millitoken rent allocation, scenario cost and quote margin only when all assumptions are supplied, while labeling remaining unpriced costs. No production charge, market rule or wallet balance changes.

## Unreleased — player-owned wheat seeds

- Added authenticated finite-depot seed purchases with a 1,000-unit player seed inventory cap, owner-scoped inventory state and a local `/play` purchase form. Production now consumes owned seeds first: the 5 TG seed cost is paid at purchase, so an owned-seed job charges 45 TG at start; the direct-depot path remains 50 TG. Jobs record `owned` or `depot` input provenance, and seed stock reconciliation includes purchases, owned inventory and both consumption paths. Real-money features remain disabled.

## Unreleased — finite local wheat seed restock

- Added a 1,000,000-unit reserve behind the existing wheat-seed depot. A local-only operator command can move at most 100,000 units per request into a depot capped at 200,000, with an exact idempotency key, reason, rules version and durable after-balances. A read-only command reconciles reserve, depot, restock and production consumption totals. No automatic or production administrator restock path is enabled.

## Unreleased — finite wheat seed input

- New wheat jobs atomically consume one unit from a finite 100,000-unit system seed depot. The existing 50 simulated TG charge now includes 5 TG for that seed and 45 TG for operations, with separate ledger destinations and job provenance. Exhaustion blocks new jobs without a charge; old jobs can still finish. The local tester and API show remaining seed stock and recipe input. There is no automatic restock or player seed trade yet.

## Unreleased — starter hand tools for wheat jobs

- Grant one basic hand hoe per starter worker, including a migration backfill for existing workers. The server requires the matching usable tool before charging for a new wheat job and records its ID. The API and local `/play` tester show tool state; older jobs retain null equipment provenance. Tool wear, repairs, material inputs and real payments are not enabled.

## Unreleased — server-backed starter farm view

- Added bounded pan controls and server-validated camera centers to the local starter farm view. Selecting a tile now shows scoped lease details or labels empty ground as decorative; workers stay aligned with their saved farm while the camera moves.
- Added a bounded, owner-scoped local `/play/world` snapshot and a lightweight 2D canvas showing the saved starter plot, nearby lease occupancy and the player's two workers.
- Worker walking, working, ready, storage-wait and short carrying visuals derive from persisted job timestamps and state. The browser never settles jobs, stock or TG.
- Added a farm zoom control; narrow screens start zoomed so workers remain visible, and players can switch back to nearby land.

## Unreleased — starter farmland lease foundation

- Added explicit, idempotent starter land renewal for configurable virtual TG, a paid-through date and two-day grace. After grace, new wheat jobs pause until renewal; rent never charges automatically and existing jobs still finish.
- Required active owned farmland for new wheat jobs and stored the plot ID; older jobs keep null plot IDs. A suspended lease blocks new starts without charging TG, while already-started jobs can finish. The rent-free date does not auto-expire a lease.
- Allocated one distinct farmland coordinate and initial seven-day rent-free lease record atomically with player registration; backfilled existing accounts in the additive migration.
- Exposed the current player's starter plot and rent standing on the local `/play` panel and a scoped read API.

## Unreleased — durable due-job check history

- Recorded each validated wheat due-job command invocation, its result counts or failure, and exposed the latest run and latest success in the read-only operator status report.
- Retained command-run records for 30 days of subsequent runs. A manual invocation also creates a record; this does not establish scheduler uptime.

## Unreleased — durable wheat completion notices

- Added a bounded local browser report of completed wheat jobs not yet acknowledged by that player, with an explicit idempotent seen action that persists across sessions.
- The notice path changes no job completion, inventory, TG or real-money state.

## Unreleased — read-only wheat job backlog

- Added `production:status` to report future, due, retry-waiting and recently completed wheat jobs without changing production or TG state.

## Unreleased — bounded browser wallet activity

- Displayed the last 10 owner-scoped TG postings on the local browser economy test page so purchases and production charges can be checked against the ledger.

## Unreleased — browser wheat and worker controls

- Added local, CSRF-protected web forms for finite wheat depot purchases and timed wheat job start/completion, backed by the existing server services.
- Displayed persisted stock, workers, recent jobs and starter TG on the browser test page; API bearer authorization remains separate.

## Unreleased — local browser session foundation

- Added local-only CSRF-protected registration, login, logout and starter-wallet display at `/play`, sharing the server's capped registration logic without creating a browser bearer token.
- Kept the existing bearer-only API mutation boundary. This page is an account test flow, not the playable world.

## Unreleased — wheat batch calibration report

- Added a read-only operator command comparing the current wheat recipe charge and settled market history with hypothetical one-batch sale outcomes at the market bounds, depot price and observed volume-weighted price.
- The report flags references outside the order band and fee-rounding cases that cannot settle. No rule, trade, balance or real-money feature changed.

## Unreleased — circular wheat trade candidates

- Added an operator-only, read-only report for three-account settled wheat trade cycles with at least two fills on each directed edge.
- The report is bounded and changes no case, block, order, TG or inventory state. It is a candidate for human review, not proof of collusion.

## Unreleased — governed market role requests

- Added a bearer-token-and-role-gated API for two distinct administrators to propose and decide reviewer, proposal-approver and appeal-decider role changes.
- Recorded request and checker IDs in role assignment audits; no administrator is assigned by migration, and the API cannot change its own administrator role. No market enforcement is added.

## Unreleased — scoped proposal approval permission

- Added a separate `market_proposal_approver` role and `market:proposal-decide` token ability for approve/reject decisions. Both the reviewer and proposal approver roles must remain assigned to the checker.
- The local role command records grants/revocations; migration assigns the role to no account. Proposal approval still creates no active trade block.

## Unreleased — scoped appeal decision permission

- Added a separate `market_appeal_decider` role and `market:appeal-decide` token ability for appeal verdicts. Both the reviewer and appeal decider roles must remain assigned at decision time.
- Local role grants and revocations are audited; no account is granted the new role by migration. Trade enforcement remains disabled.

## Unreleased — independent appeal verdicts

- Added accept/deny appeal decisions by a reviewer separate from the player, proposer and checker, with recorded reason and time.
- Accepting one appeal withdraws the recommendation and closes other pending appeals for it; affected players can see their own outcome. No active trade block or wallet mutation is created.

## Unreleased — player review notices and appeal intake

- Added an account-scoped, pull-based notice feed for approved market review recommendations and one idempotent appeal per affected player.
- Added a reviewer-only pending appeal queue. No appeal verdict, active trade block or wallet change is performed.

## Unreleased — two-reviewer market block proposals

- Added evidence-bound market block proposals and approve/reject decisions from a different reviewer, with durable actor/reason records and idempotent replay.
- Proposal approval does not create a trade block. Appeals, production role administration and enforcement remain future work.

## Unreleased — reviewer fill evidence

- Added reviewer-only, snapshot-bound wheat fill drill-down with bounded cursor pages, trading direction, order IDs and settled TG amounts. No sanction or wallet mutation is performed.

## Unreleased — market reviewer access and dismissal

- Added a local-only, audited market reviewer role grant/revoke command; reviewer login receives a scoped `market:review` bearer ability.
- Added role-and-token-gated case listing and idempotent dismissal with a recorded actor and reason. New fills can reopen a dismissed case for review; no trade block is created.

## Unreleased — durable wheat review signals

- Persisted repeated or two-way wheat trading-pair signals as idempotent review cases with append-only evidence events.
- Registered an hourly local scan and added operator-only commands to scan and list open cases; scans never block accounts or change TG.

## Unreleased — wheat band scenario benchmark

- Added a repeatable Node calibration report that reads the current Laravel wheat limits and compares them with seeded agriculture price proxies across seven scenarios and four population sizes.
- Recorded reference and sale-active price ranges and outside-band counts without changing the provisional market rule or enabling player orders.

## Unreleased — settled wheat history and review signals

- Added authenticated daily wheat fill price history with volume-weighted price, low/high price and trade volume for a bounded 1–30-day UTC window.
- Added an operator-only command that reports repeated or two-way trading pairs for manual review without blocking accounts.
- Indexed fill history and tested the read permissions, aggregation and monitoring command.

## Unreleased — published wheat market limits

- Published versioned, read-only wheat order rules for authenticated players and enforced a provisional 1–200 TG/unit, 1,000-unit band on new internal orders.
- Preserved exact order replay after a rule change and verified read ability, rollback and limits in SQLite/MySQL suites.
- Closed the previously delayed unauthenticated API regression gate; the player order mutation API remains closed.

## Unreleased — local test readiness

- Fixed unauthenticated API requests without a JSON `Accept` header to return 401 instead of a missing-login-route 500.
- Verified the local sandbox dashboard and Laravel health endpoint, and a live baseline simulation request.

## Unreleased — scheduled wheat completion

- Added a minute-based Laravel command that settles due wheat jobs through the existing one-time production transaction.
- Deferred full-inventory jobs for five minutes to let later due work proceed; exposed retry time in production state.
- Tested early timing, one-time settlement, blocked retry and schedule registration. A persistent schedule runner is not deployed.

## Unreleased — market storage and abuse guards

- Reserved future wheat storage for open buy orders, including migration backfill, partial-fill consumption and cancellation release.
- Added a configurable rolling-hour order limit and an internal symmetric trade-block list for explicitly recorded account pairs.
- Added SQLite and multi-process MySQL tests for storage, velocity and legacy migration behavior; kept the player order API closed.

## Unreleased — wheat inventory ceiling and market race

- Added one configurable wheat inventory ceiling enforced by production completion, finite NPC purchases and internal market fills.
- Verified over-capacity rollback on each path and a MySQL process race between order cancellation and fill.

## Unreleased — timed wheat production

- Added two starter workers per account and server-timed wheat jobs with fixed test TG cost and one-time wheat output.
- Added authenticated production state/start/complete routes, ownership and replay checks, and an end-to-end production-to-market backend test.
- Verified a due job completes once when two newly booted PHP processes race on isolated MySQL.

## Unreleased — finite wheat supply and MySQL concurrency

- Added an authenticated, rate-limited NPC wheat depot with 10,000 seeded units, fixed visible price, atomic TG/inventory settlement and idempotent receipts.
- Added real multi-process MySQL tests for competing buyers and simultaneous market/depot request replay; retained the SQLite suite for portable default testing.
- Kept the player order API closed and reward eligibility at zero.

## Unreleased — internal market settlement slice

- Added wheat inventory, buy/sell orders, reservation accounting and persisted fills to the Laravel API database.
- Added atomic matching at the seller's ask, price-improvement refunds, virtual sale tax/market fee postings, idempotent order keys, self-trade protection and cancellation release.
- Added transaction tests; kept the player order API closed until inventory production and MySQL concurrency checks exist.

## Unreleased — typed contracts and Laravel API foundation

- Added project-local TypeScript typechecking and shared simulation/API contracts.
- Scaffolded Laravel 13 with Sanctum authentication, local SQLite setup, and tested register/login/profile/logout endpoints.
- Added a cross-platform local setup command and an auditable, capped starter TG ledger with authenticated player statements. Real payment and withdrawal routes remain absent.

## Unreleased — SOE balancing controls

- Added configurable DEBS activation/deactivation buffers and cooldown.
- Logged every SOE count change and funding-forced shutdown in monthly simulation output and the dashboard.
- Added tests for threshold, cooldown and finite-budget override behavior.

## Unreleased — scenario comparison slice

- Added same-seed baseline comparisons in the dashboard, API and CLI, with monthly deltas and CSV export.
- Added declining activity and cash revenue stress presets plus a simulated quote demo config.
- Added tests for comparison determinism, stress outcomes and CLI/API exports.

## Unreleased — foundation and first economic sandbox slice

- Initialized a project-local Git repository.
- Added a dependency-free Node aggregate simulation, finite TG ledger and simulated cash treasury.
- Added a loopback dashboard, JSON API, CLI JSON/CSV export, environment check and automated tests.
- Documented implemented rules, architecture, schema proposal, security boundary and remaining work.
