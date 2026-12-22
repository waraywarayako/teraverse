# PROGRESS

## 2026-12-22 UTC — Codex, starter hand tools for wheat production

Branch: `main`; last verified feature commit `8f7feff` (`Require starter hand tools for wheat jobs`), based on `229862f`. The owner-authorized normal push to GitHub succeeded after confirming the remote still pointed to `229862f`. Verify this final handoff commit, `origin/main` and a clean working tree before continuing.

Milestones A and B remain **in progress**; Milestone C still has only an early local 2D visual slice. New registration atomically grants one basic hand hoe per starter worker. The additive migration backfills tools from existing worker slots and adds nullable `production_jobs.equipment_id` for legacy jobs. Starting a new wheat job locks and validates the server-selected, player-owned tool for that worker before any TG debit; a missing/unusable tool returns 409. The job records the tool ID, and the API/local `/play` panel expose tool state. Two equipped workers can start concurrent jobs independently. Exact replay and already-started completion remain valid after tool state changes. There is no wear, repair, seed input, production risk, real payment or withdrawal rule.

Files changed in `8f7feff`: `server/database/migrations/2026_12_22_060000_add_starter_farm_equipment.php`, `server/app/Economy/WheatProductionService.php`, `server/app/Http/Controllers/{ProductionController,BrowserAuthController,BrowserEconomyController}.php`, `server/resources/views/play.blade.php`, `server/tests/Feature/{WheatProductionApiTest,BrowserEconomyTest,MySqlMarketConcurrencyTest}.php`, `README.md`, `server/README.md`, `CHANGELOG.md` and `docs/{API,ARCHITECTURE,DATABASE,TESTING}.md`. This handoff updates `docs/{PROGRESS,NEXT_TASKS,DECISIONS,KNOWN_ISSUES}.md`.

Verification: `cd server; php artisan test --compact --filter=WheatProductionApiTest` passed 11/11, 143 assertions; `php artisan test --compact` on in-memory SQLite passed 76/85 with 9 MySQL-only skips, 1,068 assertions. The same `php artisan test --compact` with process-local `DB_CONNECTION=mysql`, `DB_DATABASE=terraverse_codex_test`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_USERNAME=root`, `DB_PASSWORD=''` passed 85/85, 1,155 assertions. `php artisan test --compact --filter=BrowserEconomyTest` passed 3/3, 64 assertions. `php vendor/bin/pint --test --format agent` and `git diff --cached --check` passed. Root Node tests/typecheck were not rerun because no Node/JS code changed. `php artisan config:show database.default` confirmed local SQLite; `php artisan migrate --force` applied the additive tool migration to the local tester DB. Read-only `Invoke-WebRequest` on the already-running local server returned HTTP 200 from `/up` and `/play`. No owner-account production or rent action was invoked during this check.

Owner check: open `http://127.0.0.1:8000/play`, sign in and inspect **Grow wheat**. Both worker rows should show `hand hoe: usable`; each idle worker can start a wheat job for 50 simulated TG. A started worker moves in the existing saved-farm canvas, and completion yields 100 wheat after ten server minutes. The isolated tests cover missing/unusable-tool rejection and existing-job completion without modifying the owner's account.

Next action: add a finite, auditable seed input and reservation/consumption rule for wheat jobs, then align the calibration report with actual input and equipment costs. Independently continue market abuse safeguards, trusted administrator bootstrap, monitored scheduler operation and persisted map chunks. Calibrate the provisional rent terms before production use. Real payments and withdrawals stay disabled pending explicit authorization and documented review.

## 2026-12-22 UTC — Codex, explicit virtual starter-land rent

Branch: `main`; last verified feature commit `f0256ff` (`Add explicit starter land rent renewal`), following handoff `05e9909`. The remote `main` matched that base before the owner-authorized normal feature push, which completed without force. Verify this final handoff commit, `origin/main` and a clean working tree before continuing.

Milestones A and B remain **in progress**; Milestone C has a local visual slice but is not the full playable world. The starter lease now has a paid-through date, backfilled from the existing free-rent end. A published provisional rule charges 100 simulated starter-origin TG for seven real days only when the player explicitly renews, with two days of grace and no more than 14 days prepaid. After grace, new wheat jobs pause until renewal; an already-started job can finish. Late renewal starts a fresh period at the current time without backbilling. The authenticated API and local CSRF-protected `/play` form show the standing, amount and dates. A durable renewal record and zero-sum ledger posting use a bounded request key; exact replay does not debit again. A two-process MySQL regression found that a normal replay read after waiting on a lease lock saw a stale repeatable-read snapshot; the post-lock replay now uses a current locking read. The lease status is not automatically changed, no automatic debit runs, and no real payment/withdrawal path was enabled. These draft rates need calibration before live use.

Files changed in the feature commit: `server/app/Economy/{StarterPlotLease,WheatProductionService}.php`, `server/app/Http/Controllers/{StarterPlotController,BrowserEconomyController,ProductionController}.php`, `server/database/migrations/2026_12_22_050000_add_starter_lease_rent.php`, `server/config/game.php`, `server/routes/{api,web}.php`, `server/resources/views/play.blade.php`, `server/public/play-world.js`, `server/tests/Feature/{StarterLeaseRentTest,WheatProductionApiTest,MySqlMarketConcurrencyTest}.php`, `server/tests/Support/MarketWorker.php`, `test/play-world.test.js`, `README.md`, `server/README.md`, `CHANGELOG.md`, and `docs/{API,ARCHITECTURE,DATABASE,SECURITY,TESTING}.md`. This final handoff commit updates `docs/{PROGRESS,NEXT_TASKS,DECISIONS,KNOWN_ISSUES}.md`.

Verification: focused rent/plot/production tests first passed 14/14, 190 assertions; full SQLite after the concurrent test passed 75 with 9 MySQL-only skips, 1,047 assertions. The first two-process MySQL renewal run exposed the stale-snapshot replay; after the locking-read fix, focused rent/concurrency passed 4/4, 63 assertions. Full guarded isolated `terraverse_codex_test` MySQL passed 84/84, 1,135 assertions. After the final no-store response header, focused `StarterLeaseRentTest` passed 3/3, 55 assertions on both SQLite and MySQL; `php vendor/bin/pint --test --format agent`, root `npm test` (18/18), `npm run typecheck` and `git diff --check` passed. The ignored local database was confirmed as SQLite; `php artisan migrate --force` applied the additive migration as batch 21. `php artisan route:list --path=land --except-vendor` showed three land routes. In the existing signed-in local in-app browser, `/play` visibly showed the (0,0) farm, unchanged 99,800 starter TG, paid-through date, `paid` standing, a clearly priced **Renew land for 100 TG** button and matching map details. The button was not clicked on that account; virtual TG debit and replay were verified in isolated tests. The local Laravel server remains running for owner testing.

Owner check: at `http://127.0.0.1:8000/play`, use a disposable local account to note TG and **Land rent paid through**. Click **Renew land for 100 TG** once and confirm the date advances seven days, the wallet falls by exactly 100 test TG, and **Recent wallet activity** records `starter-land-rent`. Refresh; no extra charge should appear. The two-day grace and paused-job recovery are covered in `StarterLeaseRentTest` without changing the owner's current account dates. Worker motion and farm navigation remain available on the same page.

Next action: calibrate/approve the provisional rent terms before production use, then add input/equipment-aware wheat production and persisted map chunks in tested slices. Market abuse controls, trusted administrator bootstrap, a monitored scheduler and full offline reports remain open. Real payments and withdrawals stay disabled pending explicit authorization and documented review.

## 2026-12-22 UTC — Codex, active farmland for new wheat jobs

Branch: `main`; last verified feature commit `e439321` (`Require starter farmland for wheat jobs`), following verified map handoff `89657d2`. The GitHub remote head matched before the owner-authorized normal feature push, which completed without force. Verify this final handoff commit, `origin/main` and a clean working tree before continuing.

Milestones A and B remain **in progress**; Milestone C is still an early local visual slice. New `grow-wheat` jobs now select an active, already-started farmland lease owned by the player inside the production transaction and record its plot ID. The API returns `plotId`; the client cannot provide or change it. A missing/suspended lease rejects a new start with 409 before a TG charge or worker change. `free_rent_until` is the end of initial free rent, not a lease-expiry timestamp, so it does not suspend production or charge rent. Exact replay still returns the original job, and jobs started while a lease was active can finish after suspension. The additive nullable `production_jobs.plot_id` foreign key leaves legacy jobs intact with null provenance. No rent, renewal, equipment, seeds, water, business, payment or withdrawal mechanic was added.

Files changed in the feature commit: `server/app/Economy/WheatProductionService.php`, `server/app/Http/Controllers/{ProductionController,BrowserEconomyController}.php`, `server/database/migrations/2026_12_22_040000_record_production_plot.php`, `server/tests/Feature/{WheatProductionApiTest,BrowserEconomyTest,BrowserOfflineReportTest,ProductionStatusCommandTest,MySqlMarketConcurrencyTest}.php`, `README.md`, `server/README.md`, `CHANGELOG.md`, `docs/{API,ARCHITECTURE,DATABASE,SECURITY,TESTING}.md`. This final handoff commit updates `docs/{PROGRESS,NEXT_TASKS,DECISIONS,KNOWN_ISSUES}.md`.

Verification: focused `cd server; php artisan test --compact --filter=WheatProductionApiTest` passed 10/10 tests, 123 assertions. The first full SQLite run exposed four old fixtures that manually created workers without a plot; those fixtures were corrected to grant starter leases. The affected three classes then passed 8/8 tests, 145 assertions. Full SQLite passed 72 tests with 8 MySQL-only skips, 993 assertions. Guarded full MySQL against isolated `terraverse_codex_test` passed 80/80 tests, 1,071 assertions, including the updated legacy migration rollback and process-restart tests. `php vendor/bin/pint --test --format agent` and `git diff --check` passed. No JS changed in this slice; root `npm test` (18/18) and `npm run typecheck` passed in the immediately preceding map slice. `php artisan config:show database.default` confirmed local SQLite; `php artisan migrate --force` applied the additive migration as batch 20. After restarting the local Laravel dev server, loopback `/up` and `/play` each returned HTTP 200 from the server execution context. A default sandbox shell timed out on loopback because that sandbox is network-isolated; the server itself responded normally. No manual lease-suspension mutation was made to the owner's local test account.

Owner check: open `http://127.0.0.1:8000/play`, sign in and confirm **Starter plot**. Start a wheat job with an idle worker; it should still cost exactly 50 test TG, produce 100 wheat after ten server minutes and finish once. The existing visual worker should move while the saved job is active. The job API returns the saved `plotId` if testing with a bearer API client. A rent-free end date alone does not trigger a charge or block the job. Suspended/missing lease rejection and paid-job completion after suspension were verified with isolated tests; no UI to suspend a lease is provided.

Next action: design and test actual lease rent, renewal and expiry policy before automatic status changes, then add equipment/input-aware wheat production and persisted map chunks in small slices. Market abuse safeguards, administrator bootstrap, scheduler operation and full offline reporting remain open. Real payments and withdrawals remain disabled pending explicit authorization and documented review.

## 2026-12-22 UTC — Codex, bounded starter-map navigation

Branch: `main`; last verified feature commit `d665197` (`Add bounded navigation to starter map`), based on `9ed6847`. The GitHub remote head matched the base before the owner-authorized normal feature push, which completed without force. Verify this final handoff commit, `origin/main` and a clean working tree before continuing.

Milestones A and B remain **in progress**. Milestone C has a local visual slice, not the finished playable world. The authenticated, throttled `GET /play/world` now accepts optional nonnegative `x`/`y` camera centers no farther than two columns and one row from the owner's saved plot. It reads at most 15 occupied plots in the visible 5×3 window, returns center/bounds, rejects unknown/invalid/out-of-range fields with 422, and still reveals no other owner identity. The local Canvas shows pan buttons and canvas arrow-key navigation in overview, disables boundary directions, and shows selected-tile details from the scoped snapshot. Empty ground is explicitly decorative. Zooming into the farm recenters the saved plot; workers stay aligned to it while the camera moves. This is read-only navigation and changes no TG, inventory, job or lease state. No terrain chunks, land purchase, touch drag, market game UI or production-ready browser auth was added.

Files changed: `server/app/Economy/BrowserWorldState.php`, `server/app/Http/Controllers/BrowserWorldController.php`, `server/public/play-world.js`, `server/resources/views/play.blade.php`, `server/tests/Feature/BrowserWorldTest.php`, `test/play-world.test.js`, `README.md`, `server/README.md`, `CHANGELOG.md`, `docs/{API,ARCHITECTURE,SECURITY,TESTING,PROGRESS,NEXT_TASKS,DECISIONS,KNOWN_ISSUES}.md`. No dependency, migration, payment or withdrawal route was added.

Verification: `node --test test/play-world.test.js` passed 3/3; `node --check server/public/play-world.js` passed. Root `npm test` passed 18/18 and `npm run typecheck` passed. Focused `cd server; php artisan test --compact --filter=BrowserWorldTest` passed 2 tests/41 assertions. Full SQLite `php artisan test --compact` passed 71, skipped 8 MySQL-only tests, 977 assertions. The guarded full MySQL suite against isolated `terraverse_codex_test` passed 79/79 tests, 1,055 assertions. `php vendor/bin/pint --test --format agent` and `git diff --check` passed. In the signed-in local in-app browser, the farm at (0,0), two worker sprites, button pan to (1,0), keyboard pan to (2,0), disabled boundary buttons and decorative-tile details were observed; the owned farm and workers remained aligned at the edge. Existing local idle workers were visible, but a fresh-job walking animation was not manually rechecked in this session. The local Laravel server remains running for owner testing.

Owner check: open `http://127.0.0.1:8000/play`, sign in and find **Your starter territory**. In nearby-land view, pan east/south and select empty ground; it should say decorative and unavailable to lease. Pan to a boundary and confirm that direction disables while the saved farm and workers stay together. Focus the canvas and try arrow keys; **Zoom into farm** should recenter it. Start a wheat job with an idle worker to see walking/work animation, then collect after the server-set ready time and verify TG and wheat through the existing panels. These controls must not change balances or job results.

Next action: review lease expiry and production eligibility, then require an active owned plot and record its ID when starting new wheat jobs. Follow with input/equipment-aware production and persisted map chunks in tested slices. Market safeguards, scheduler operation, full offline reports and administrator bootstrap are still open. Real payments and withdrawals remain disabled pending explicit authorization and review.

## 2026-12-22 UTC — Codex, server-backed starter farm and responsive worker view

Branch: `main`; last verified feature commit `e50043c` (`Keep workers visible with farm zoom`), following `d1b3c55` (`Show server-backed starter farm and workers`) and verified handoff `2c7646a`. The owner authorized normal pushes to the provided GitHub repository; the remote head matched before each feature commit was pushed without force. Verify this final handoff commit, `origin/main` and a clean working tree before continuing.

Milestones A and B remain **in progress**. Milestone C now has an initial **local-only visual slice**, not a complete playable 2D world. The authenticated, throttled, no-store `GET /play/world` reads the current player's starter plot, at most 35 nearby occupied plots without other owner IDs, and up to 20 owned worker states. It derives growing/ready/storage-wait/short carrying activity from persisted job timestamps and the server clock. A dependency-free 2D canvas on `/play` shows a highlighted farm and small worker sprites. Workers walk to the field, move while growing, wait when ready or storage-blocked, and briefly carry wheat after server-recorded completion, including a quick reload after manual Collect. Narrow screens start with an enlarged farm view, and a button toggles between farm and nearby land. The client polls every five seconds while a worker is busy and fifteen while idle, stops visual updates when hidden, and respects reduced motion. No canvas action changes TG, inventory, job completion or authority. The surrounding ground is decorative; no terrain generation, chunk API, business placement, pan controls, market UI or production-ready browser auth was added. The preferred Phaser/Vue client remains future work.

Files changed across the feature commits: `server/app/Economy/BrowserWorldState.php`, `server/app/Http/Controllers/BrowserWorldController.php`, `server/routes/web.php`, `server/public/play-world.js`, `server/resources/views/play.blade.php`, `server/tests/Feature/BrowserWorldTest.php`, `test/play-world.test.js`, `README.md`, `server/README.md`, `CHANGELOG.md`, and `docs/{API,ARCHITECTURE,SECURITY,TESTING}.md`. This final handoff commit updates `docs/{PROGRESS,NEXT_TASKS,DECISIONS,KNOWN_ISSUES}.md`. No dependency, migration, real-money route or player market order route was added.

Verification: after the visual world state, full SQLite `cd server; php artisan test --compact` passed 71 tests, skipped 8 MySQL-only tests, 964 assertions. Full guarded isolated `terraverse_codex_test` MySQL passed 79/79 tests, 1,042 assertions. After zoom, focused `php artisan test --compact --filter=BrowserWorldTest` passed 2 tests/30 assertions. Root `npm test` passed 17/17 tests and `npm run typecheck` passed before zoom; focused `node --test test/play-world.test.js` passed 2/2 and `node --check server/public/play-world.js` passed after zoom. `php vendor/bin/pint --test --format agent`, `php artisan route:list --path=play --except-vendor` (9 routes) and `git diff --check` passed. In the existing signed-in local in-app browser, `/play` visibly rendered the persisted farm at (0,0), two worker sprites and their `ready` status. At a 390px viewport, the farm started zoomed with clearly larger workers; clicking **Show nearby land** returned to overview, and the viewport was reset. This was a visual read of idle/ready workers; live walking/carrying during a fresh job has not yet been observed manually. The local Laravel server was started for that check and left running for owner testing. No low-end frame-rate benchmark has run.

Owner check: open `http://127.0.0.1:8000/play` while the local server runs, sign in, and find **Your starter territory**. On a phone-sized screen it should start zoomed; use **Show nearby land** and **Zoom into farm** to compare views. If the two workers are busy with old ready jobs, click **Collect wheat** first. Start one wheat job and watch its worker walk to the field and move there while the saved job is active. The status should change to ready after ten server minutes; Collect should credit wheat exactly once. A quick return animation appears after server completion, including on a quick reload. Refresh and verify plot coordinates, TG, wheat and job history remain authoritative. The map may need a refresh if the local server was restarted.

Next action: make the local world more interactive with bounded pan and selected-plot details, then tie production start to an active owned plot with a recorded plot ID and reviewed lease-expiry policy. Add equipment/inputs and broader client flows in tested slices. Do not call this the finished Milestone C world. Persistent schedule operation, full offline reporting, market abuse controls and trusted production admin bootstrap remain open. Real payments and withdrawals remain disabled.

## 2026-12-22 UTC — Codex, due-run monitoring and starter farmland lease

Branch: `main`; last verified feature commit: `f8d0856` (`Assign starter farmland leases on registration`), following `2d5e500` (`Record wheat due command runs`) and prior verified `313bc2f`. Both feature commits were pushed normally to the owner-authorized GitHub `main` without force after the remote head matched the expected prior commit. Verify the final handoff commit, `origin/main` and clean working tree before resuming.

Milestones A and B remain **in progress**; Milestone C's playable 2D world is unstarted. `production:complete-due` now records a durable start and success/failure with checked/deferred counts. The read-only `production:status` shows its last run and last success; runs older than 30 days are pruned on the next due check. A manual run produces the same record, and an interrupted process can leave a `started` row. This is operational evidence, not proof of a persistent schedule runner. No player IDs or TG changes are stored in run records.

Registration now atomically creates a distinct initial farmland coordinate in the starter territory and a lease record with seven configurable rent-free days, alongside existing starter TG and workers. The additive migration backfills existing local accounts using stable user-ID-derived grid coordinates. The current player's record is visible at local `/play` and `GET /api/land/starter` with `game:read`. No lease rent, renewal, transfer, plot-based production check, terrain generation or map rendering exists yet. The initial rent-free date is descriptive until those rules are implemented. No real payment or withdrawal path was enabled.

Files changed across the feature commits: `server/app/Economy/{ProductionDueRunRecorder,WheatProductionStatus,StarterPlotLease,PlayerRegistration}.php`, `server/app/Http/Controllers/{StarterPlotController,BrowserAuthController}.php`, `server/database/migrations/2026_12_22_{020000_create_production_due_runs,030000_create_starter_plot_leases}.php`, `server/routes/{console,api}.php`, `server/config/game.php`, `server/resources/views/play.blade.php`, `server/tests/Feature/{ProductionStatusCommandTest,StarterPlotLeaseTest,BrowserAuthTest,MySqlMarketConcurrencyTest}.php`, `README.md`, `server/README.md`, `CHANGELOG.md` and `docs/{API,DATABASE,TESTING}.md`. This handoff commit updates the four tracking files. No dependency or player market order route was added.

Verification: after due-run monitoring, `cd server; php artisan test --compact --filter=ProductionStatusCommandTest` passed 3 tests/39 assertions; full SQLite passed 68, skipped 8 MySQL-only tests, 916 assertions; guarded isolated MySQL `terraverse_codex_test` passed 76/76, 994 assertions. After the starter plot change, focused SQLite and MySQL `--filter=StarterPlotLeaseTest` each passed 1/17. Full SQLite passed 69, skipped 8 MySQL-only tests, 936 assertions; full guarded MySQL passed 77/77, 1,014 assertions. The first MySQL run found that the new test assumed user IDs started at 1; the assertion was corrected to derive coordinates from actual IDs, then focused and full MySQL passed. `php vendor/bin/pint --test --format agent` and `git diff --check` passed. The additive migrations were applied to the confirmed local SQLite database as batches 18 and 19; a read-only local count showed 1 user and 1 lease. The temporary loopback server returned HTTP 200 from `/play` when run outside the managed network sandbox and was stopped afterward. Initial sandboxed HTTP probes timed out because the sandbox could not reach its loopback server; they are not counted as passing checks.

Owner check: run `cd server; php artisan serve --host=127.0.0.1 --port=8000`, open `http://127.0.0.1:8000/play` and sign in or register a local test account. Confirm **Starter plot** shows a farmland coordinate and initial rent-free date; sign out/in and confirm the same coordinate. In a separate terminal, `cd server; php artisan production:status` shows `lastDueRun` and `lastSuccessfulDueRunAtUtc`. Run `php artisan production:complete-due` once on local test data, then rerun status to see a successful run even if zero jobs were ready. Do not infer the schedule runner is alive from this manual check.

Next action: connect production start to an active owned plot lease and record plot ID/rule version per job, but design renewal/expiry behavior before enforcing the rent-free date; add input/equipment checks in small slices. Establish persistent local schedule operation and monitoring, then build the real 2D world. Market abuse, trusted production admin bootstrap, reviewed enforcement/release and full offline reporting remain pending. Keep real payments and withdrawals disabled.

## 2026-12-22 UTC — Codex, durable unseen wheat completions

Branch: `main`; last verified feature commit: `1de2be58feaee68207a9149ec6a79910d26698ab` (`Add durable wheat completion notices`), based on prior verified `f7b05286885d99a46b40bfd0af140c6b210cfc86`. The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`); the feature commit was pushed and `origin/main` refreshed. Verify the final handoff commit and working tree before continuing.

Milestone A and B remain **in progress**; Milestone C's 2D world is unstarted. Added `production_report_acknowledgements` and `OfflineProductionReport` to show up to 20 completed `grow-wheat` jobs that the current player has not marked seen. The local `/play` page displays each completed job's wheat output and completion time, plus a `hasMore` message when applicable. Its CSRF-protected, throttled acknowledgment form records only the displayed IDs after checking completed status and ownership. Exact replay is idempotent; a later completion appears even after prior acknowledgments. The report persists across logout/login and changes no TG, inventory, worker or job completion state. It is an unseen-completion notice, not a full report of the actual time offline. Existing completed jobs appear at first use. Real payments and withdrawals remain disabled.

Files changed: `server/app/Economy/OfflineProductionReport.php`, `server/app/Http/Controllers/{BrowserAuthController,BrowserEconomyController}.php`, `server/database/migrations/2026_12_22_010000_create_production_report_acknowledgements.php`, `server/resources/views/play.blade.php`, `server/routes/web.php`, `server/tests/Feature/{BrowserOfflineReportTest,MySqlMarketConcurrencyTest}.php`, `README.md`, `server/README.md`, `CHANGELOG.md`, and `docs/{API,ARCHITECTURE,DATABASE,SECURITY,TESTING}.md`. This handoff commit updates the four shared tracking files. No dependency, payment, withdrawal or player order route was added.

Verification: focused `cd server; php artisan test --compact --filter=BrowserOfflineReportTest` passed 2 tests/43 assertions on SQLite and guarded isolated `terraverse_codex_test` MySQL. The isolated MySQL legacy migration rollback test passed 1/3 after its step count advanced to 13. Full SQLite `php artisan test --compact` passed 66 tests, skipped 8 MySQL-only tests, 896 assertions. Full isolated MySQL passed 74 tests/974 assertions. `php vendor/bin/pint --test --format agent` and `git diff --check` passed; `php artisan route:list --path=play --except-vendor` showed 8 browser routes. The additive migration was applied to the ignored local SQLite database as batch 17 after confirming `database.default=sqlite`; live loopback `GET /play` returned HTTP 200 afterward.

Owner check: open the already-running `http://127.0.0.1:8000/play` page or start Laravel with `cd server; php artisan serve --host=127.0.0.1 --port=8000`. After a wheat job completes, refresh and find **New production completions**. Note the output quantity, click **Mark these completions seen**, refresh and sign out/in. The notice should remain cleared; wheat inventory, TG and recent wallet activity should not change from acknowledging it. If more than 20 jobs are unseen, repeat to reveal the next page. No special test data reset is needed.

Next action: operate and monitor a persistent local schedule runner and design a fuller per-player offline report; add starter plot/lease and input-aware production in verified slices. Market readiness, trusted administrator bootstrap and reviewed enforcement remain gates before any player order route. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-22 UTC — Codex, read-only wheat production backlog

Branch: `main`; last verified feature commit: `c49ab7ad37ce059d6ce2e3833d7d9f22a0905ea5` (`Report wheat production backlog without settling jobs`). The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`); the feature commit was pushed and `origin/main` refreshed. Verify the final handoff commit and working tree before continuing.

Milestone A and B remain **in progress**. Added `php artisan production:status`, a read-only JSON report of wheat jobs that are future, immediately ready, waiting for retry, or completed in the last 24 hours. It includes the oldest immediately ready timestamp but no player identifiers. It neither settles jobs nor proves that a scheduler process is operating. A local command run returned zeros for all counts on 2026-12-22. The local `/play` browser economy test panel from the preceding feature commits remains available; Milestone C's 2D world is unstarted. Real payments and withdrawals remain disabled.

Files changed in the feature commit: `server/app/Economy/WheatProductionStatus.php`, `server/routes/console.php`, `server/tests/Feature/ProductionStatusCommandTest.php`, `README.md`, `server/README.md`, `CHANGELOG.md`, `docs/ARCHITECTURE.md` and `docs/TESTING.md`. This handoff commit updates `docs/{PROGRESS,NEXT_TASKS,DECISIONS,KNOWN_ISSUES}.md`. No schema, dependency or existing settlement rule changed.

Verification: `cd server; php artisan test --compact --filter=ProductionStatusCommandTest` passed 1 test/19 assertions on SQLite and guarded isolated `terraverse_codex_test` MySQL. Full SQLite `php artisan test --compact` passed 64 tests, skipped 8 MySQL-only tests, 853 assertions. Full isolated MySQL passed 72 tests/931 assertions. `php vendor/bin/pint --test --format agent` and `git diff --check` passed. `php artisan production:status` on the ignored local database returned `pending=0`, `ready=0`, `waitingForRetry=0`, `future=0` and `completedLast24Hours=0`. No scheduler process was started by this command.

Owner check: after starting a wheat job at `http://127.0.0.1:8000/play`, run `cd server; php artisan production:status`. Expect `future` to increase. After its 10-minute ready time without `schedule:work`, expect `ready` to increase. After using **Collect wheat** or running the schedule worker, expect `pending` to fall and `completedLast24Hours` to increase. Use only local test data. Next: a durable per-player offline production summary and monitored schedule runner, then starter plot/lease and input-aware production. Market readiness and reviewed administration remain gates before a player order route.

## 2026-12-22 UTC — Codex, local browser economy test flow

Branch: `main`; last verified feature commit: `1f6cc513bda6a6f70c0a092602f86450976f3d58` (`Show bounded wallet activity in local play test`). This session also pushed `a8c09d7` (browser session foundation) and `9925a81` (browser wheat/worker controls) after the ring-query research note `bede246`. The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). `origin/main` matched each pushed feature commit when checked. Verify the final handoff commit and clean tree before continuing.

Milestone A and B remain **in progress**; Milestone C's 2D world is unstarted. The local/testing-only `http://127.0.0.1:8000/play` page now registers/logs in with Laravel's session and CSRF-protected forms, issues the same capped 100,000 starter TG and two workers as API registration without creating a bearer token, and shows wallet, wheat inventory, finite depot stock, workers and recent jobs. Authenticated forms buy wheat, start a timed `grow-wheat` job and collect it after server time using the existing transactional services and idempotency keys. The last 10 owner-scoped TG postings show the actual charges. Logout invalidates the session; market role administrators cannot use the player panel. The existing API mutation routes still require bearer tokens. There is no map, lease, business, player order route, payment or withdrawal UI.

Files changed across the three feature commits: `server/app/Economy/{PlayerRegistration,TerraGoldLedger}.php`, `server/app/Http/Controllers/{AuthController,BrowserAuthController,BrowserEconomyController}.php`, `server/resources/views/play.blade.php`, `server/routes/web.php`, `server/tests/Feature/{BrowserAuthTest,BrowserEconomyTest}.php`, `README.md`, `server/README.md`, `CHANGELOG.md`, and `docs/{API,ARCHITECTURE,SECURITY,TESTING}.md`. This final handoff updates `docs/{PROGRESS,NEXT_TASKS,DECISIONS,KNOWN_ISSUES}.md`. No dependency or schema was added.

Verification on this machine:

- `cd server; php artisan test --compact --filter=BrowserAuthTest` — 3 passed, 50 assertions after the final bearer-boundary assertion; isolated MySQL focused rerun also passed 3/50. The full suites after session auth were SQLite 68 total, 60 passed, 8 MySQL-only skipped, 769 assertions, and isolated MySQL 68 passed/847 assertions.
- `cd server; php artisan test --compact --filter=BrowserEconomyTest` — after wheat controls, SQLite and guarded isolated MySQL each passed 2 tests/54 assertions. Full SQLite then passed 62 tests with 8 MySQL-only skips/825 assertions; full isolated MySQL passed 70 tests/903 assertions. After adding recent wallet activity, focused SQLite and isolated MySQL each passed 3 tests/63 assertions. No full-suite rerun was needed after the final read-only method and focused verification.
- `cd server; php vendor/bin/pint --test --format agent` — passed after formatting the edited controller outside the managed filesystem sandbox, which reports PHP workspace files unwritable. `php artisan route:list --path=play --except-vendor` showed 7 browser routes. `git diff --check` passed.
- Live loopback `GET /play` returned HTTP 200, and `POST /play/login` without a CSRF token returned 419 while a temporary local Laravel server was running. The server was stopped after the check. No browser visual/layout or low-end performance test has run.

Owner check: run `cd server; php artisan serve --host=127.0.0.1 --port=8000`, open `http://127.0.0.1:8000/play`, register with a unique test email and 12-character password, buy 1 wheat (starter TG should fall from 100,000 to 99,990), start one worker job (to 99,940), wait 10 minutes, refresh and collect 100 wheat (inventory 101). The **Recent wallet activity** section should show the 10 TG depot charge and 50 TG production charge. Sign out and in; state should persist. Alternatively run `php artisan schedule:work` in a second terminal and let the due job settle automatically. Use only local test data. See `README.md` and `docs/TESTING.md`.

Next action: extend the local browser test flow with an offline production summary, then build the authoritative starter lease/plot and input-aware production foundation before a 2D map. Continue market readiness, administrator bootstrap and reviewed enforcement before any player order route. Ring scanning remains manual until a target-workload and false-positive study. Real payments/withdrawals remain disabled.

## 2026-12-22 UTC — Codex, ring-query index experiment

Branch: `main`; starting and last verified commit: `b6a0d7dc8a65cf7c0d4a10dca07c903b7aff5027`. A proposed `(product_id, created_at)` market-fill index was tested in SQLite and the isolated `terraverse_codex_test` MySQL schema, then removed before this documentation commit because MySQL did not choose it in the representative sample. No application or migration change remains from the experiment. Real payments and withdrawals remain disabled.

Verification: `cd server; php artisan test --compact --filter=MarketMonitorCommandTest` passed 2 tests/32 assertions with the temporary index. Full SQLite passed 57 tests, skipped 8 MySQL-only tests, 722 assertions. The first full MySQL run found a temporary migration rollback dependency: MySQL used the composite index for the product foreign key and would not drop it without a replacement. After fixing that temporary rollback, full MySQL passed 65 tests/800 assertions. The index and test edits were then removed; `git status --short --branch` and `git diff --check` showed the original clean branch before these notes.

A rollback-only Tinker benchmark inside `terraverse_codex_test` used 300 synthetic users, 600 orders, 30,000 recent and 30,000 40-day-old wheat fills. `market:monitor-wheat-rings` returned 100 rings. Query timing was 122.03 ms normally and 62.13 ms with `IGNORE INDEX (market_fills_product_window_idx)` in this single run. Both `EXPLAIN` plans scanned all 60,000 fills and used a temporary/filesort edge aggregation; neither chose the new index. Counts of users/orders/fills were `[0,0,0]` before and after the transaction rollback. These warm-run timings are not a stable performance comparison or target-scale benchmark. No claim of improvement is made.

Next action: establish the first-party browser session/CSRF foundation for owner testing, while leaving the existing bearer API and player order route unchanged. Later ring work needs an agreed workload, repeated measurements and legitimate supply-chain review before persistence or scheduling.

## 2026-12-21 UTC — Codex, wheat batch calibration and preliminary ring cost

Branch: `main`; last verified code commit: `3af703d22d43bbbf7d3c25b31d80d81a7644832e` (`Add read-only wheat batch calibration report`), based on prior verified remote head `dee9d521dc76c8938c6cbb2085e8d1ee75268434`. The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Check the final handoff commit, remote head and working tree before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C playable browser world is unstarted. Added operator-only `php artisan market:calibrate-wheat --days=30`. It reads the current wheat production recipe, finite depot price, virtual sale tax and market fee, and 1–30 UTC days of actual settled-fill history. It reports sample one-batch sales at the published minimum/maximum, depot price and observed volume-weighted price when available. The report flags out-of-band references and fee-rounding cases that cannot settle. `afterRecipeCostTG` includes only the existing recipe charge, not land, inputs, equipment, wages, utilities, transport, unsold inventory or demand. It does not alter prices, trades, TG or real-money settings. The existing Node agriculture proxy remains separate.

A preliminary, rollback-only ring-query benchmark used the isolated `terraverse_codex_test` MySQL database: 300 synthetic users, 600 orders and 30,000 fills forming 100 three-account cycles. The read-only ring query returned 100 candidates in 1,560.15 ms on this machine; `EXPLAIN` showed a materialized edge aggregate with temporary table/filesort and a `market_fills_product_id_foreign` lookup. Counts for the synthetic users, orders and fills were zero after rollback. This is one local sample, not target-volume validation or a false-positive study. The ring report remains manual and read-only; persistence or scheduling was deferred.

Files changed in the feature commit: `server/app/Economy/WheatMarketCalibration.php`, `server/routes/console.php`, `server/tests/Feature/WheatMarketCalibrationCommandTest.php`, `server/README.md`, `docs/GAME_RULES.md`, `docs/TESTING.md` and `CHANGELOG.md`. This handoff commit updates `docs/PROGRESS.md`, `docs/NEXT_TASKS.md`, `docs/DECISIONS.md` and `docs/KNOWN_ISSUES.md`. No dependency, schema, player order route, payment or withdrawal change was made.

Verification on this machine:

- `cd server; php artisan test --compact --filter=WheatMarketCalibrationCommandTest` — 2 passed, 26 assertions.
- `cd server; php artisan test --compact` — SQLite: 65 total, 57 passed, 8 MySQL-only skipped, 721 assertions. With `DB_CONNECTION=mysql`, `DB_DATABASE=terraverse_codex_test` and loopback test credentials: 65 passed, 799 assertions. Both full suites had 0 failures.
- `cd server; php vendor/bin/pint --test --format agent` and `git diff --check` — passed. The PHP test runner's file-readable check failed inside the managed filesystem sandbox even though the files existed; rerunning outside that sandbox passed. This was a runner permission issue, not a test failure.

Next action: benchmark/optimize the ring SQL at an agreed target volume and measure legitimate supply-chain candidates before deciding on review storage or scheduling. Extend wheat cost calibration with actual land, labor, inputs, equipment and demand as those systems are built; do not infer fair prices from the starter recipe alone. Complete production administrator bootstrap, governed enforcement/release, broader concurrency and authorization review, then first-party browser session/CSRF and Milestone C. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, read-only three-account wheat cycle report

Branch: `main`; feature commit: `70ce5b2` (`Report candidate circular wheat trades`), based on verified remote commit `3f6c13fb3cf514d3152774c18667f4a3e80e7054` (`Document governed market role administration`). The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify final documentation commit, remote head and clean tree before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added operator-only `market:monitor-wheat-rings --days=7 --limit=20`, a read-only report of directed three-account wheat cycles derived from settled fills. Each seller-to-buyer edge needs at least two fills in the bounded UTC window; the smallest seller ID canonicalizes rotations of a directed cycle. A real A-to-B-to-C-to-A test has no pair monitor signal at that threshold but produces one ring candidate. The command stores no case, makes no automated accusation or sanction, and changes no trade, TG, inventory, payment or withdrawal state. It does not identify hidden related accounts. No playable client or app wrapper was added. The delivery order remains server-backed browser game first, desktop/mobile wrappers later.

Files changed: `server/app/Economy/WheatMarketMonitor.php`, `server/routes/console.php`, `server/tests/Feature/MarketMonitorCommandTest.php`, `CLAUDE.md`, `CHANGELOG.md`, `server/README.md`, and shared architecture, decisions, game rules, security, testing and handoff docs. No schema, dependency, player order route or finance change was added.

Verification on this machine:

- Focused SQLite `cd server; php artisan test --compact --filter="MarketMonitorCommandTest"` — 2 passed, 29 assertions before the additional pair-monitor assertion. Full SQLite `cd server; php artisan test --compact` after that assertion — 63 total, 55 passed, 8 MySQL-only skipped, 695 assertions, 0 failed.
- Guarded isolated MySQL `terraverse_codex_test` focused ring tests — 2 passed, 31 assertions. Full guarded MySQL `cd server; php artisan test --compact` with isolated connection variables — 63 passed, 773 assertions, 0 failed.
- `cd server; php vendor/bin/pint --test --format agent` — passed. `git diff --check` passed; pre-push `origin/main` matched the starting commit.

Next action: benchmark ring query cost and false positives at target market volume, design evidence persistence and reviewed scheduling before any account action. Continue hidden-account detection, wheat-specific calibration, production administrator bootstrap, governed enforcement/release, offline economy and then Milestone C. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, two-administrator market role requests

Branch: `main`; feature commit: `2827186` (`Add two-administrator market role requests`), based on verified remote commit `0a45e35e6b219cd6a9ff83ab73b1c4017a92f1e8` (`Document proposal approver scope and verification`). The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify final documentation commit, remote head and clean tree before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added an unassigned `market_role_admin` DB role and `market:roles` token ability; new admin login tokens omit game play abilities. A current bearer-scoped administrator can create a bounded, idempotent grant/revoke request for reviewer, proposal-approver or appeal-decider roles; a different current administrator can approve or reject it. Neither actor may target itself or an administrator, and the API cannot change the admin role. Approved changes record whether an assignment changed and link the assignment event to the deciding actor and request ID. Rejected requests change no role. Local-only role grants remain for test/bootstrap; a trusted production administrator bootstrap and operational review are still needed. No user role assignment, active block, player order, TG, inventory, payment or withdrawal mutation was added by migration. No local user received the admin role.

Files changed: `server/database/migrations/2026_12_21_120000_create_market_role_change_requests.php`, `server/app/Economy/{MarketReviewerRoles,MarketRoleChangeRequests}.php`, `server/app/Http/Controllers/{AuthController,MarketRoleChangeController}.php`, `server/routes/{api,console}.php`, `server/tests/Feature/{MarketRoleChangeApiTest,MySqlMarketConcurrencyTest}.php`, `CHANGELOG.md`, `server/README.md`, and shared API, architecture, database, decisions, rules, security, testing and handoff docs. No dependency or player order route was added.

Verification on this machine:

- Focused SQLite `cd server; php artisan test --compact --filter="MarketRoleChangeApiTest|MarketReviewApiTest|test_capacity_migration_backfills_existing_open_buy_orders"` — 6 total, 5 passed, 1 MySQL-only skipped, 97 assertions. After narrowing admin login token abilities, focused `--filter="MarketRoleChangeApiTest|AuthApiTest"` — 8 passed, 98 assertions. Final full SQLite `cd server; php artisan test --compact` after the decision-time admin-target regression — 62 total, 54 passed, 8 MySQL-only skipped, 677 assertions, 0 failed.
- Guarded isolated MySQL `terraverse_codex_test` focused role/reviewer/proposal/appeal/twelve-migration rollback filter — 12 passed, 214 assertions. Final full guarded MySQL `cd server; php artisan test --compact` with isolated connection variables after the token and target checks — 62 passed, 756 assertions, 0 failed.
- `cd server; php vendor/bin/pint --test --format agent` — passed after the token adjustment. `cd server; php artisan migrate --force` applied the additive role-request/admin-role migration to local SQLite without assigning a user role. `cd server; php artisan route:list --path=api/admin/market/role-requests --json` listed three Sanctum-protected, throttled routes. `git diff --check` passed; pre-push `origin/main` matched the starting commit.

Next action: reviewed production administrator bootstrap and operational role governance, then governed enforcement/reversible release, notice delivery, linked-account/ring detection and wheat-specific calibration before player order routes. Continue market-scale stress, offline economy and Milestone C. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, scoped market proposal approval permission

Branch: `main`; feature commit: `081d1eb` (`Scope market proposal decisions to approvers`), based on verified remote commit `25edda8f3c5258250a23ccd78c59b6e67f2dccda` (`Document scoped appeal decision permission`). The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify final documentation commit, remote head and clean tree before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added a separate `market_proposal_approver` role, granted to no account by migration, and a `market:proposal-decide` bearer ability. Proposal approval/rejection now requires both current reviewer and proposal-approver DB roles plus the dedicated bearer ability, with the DB roles checked under the checker user lock. A checker must still be a different account from the proposer. New login tokens receive the decision ability only when both roles are present; the local-only role command supports audited grant/revoke. Approval remains a recommendation only. No active block, player order, TG, inventory, payment or withdrawal mutation was added. No local user received any reviewer role.

Files changed: `server/database/migrations/2026_12_21_110000_add_market_proposal_approver_role.php`, `server/app/Economy/{MarketReviewerRoles,MarketBlockProposals}.php`, `server/app/Http/Controllers/{AuthController,MarketBlockProposalController}.php`, `server/routes/console.php`, `server/tests/Feature/{MarketBlockProposalApiTest,MarketReviewApiTest,MySqlMarketConcurrencyTest}.php`, `CHANGELOG.md` and shared API, architecture, database, decisions, game rules, security, testing and handoff docs. No dependency or player order route was added.

Verification on this machine:

- Focused SQLite `cd server; php artisan test --compact --filter="MarketBlockProposalApiTest|MarketReviewApiTest|test_capacity_migration_backfills_existing_open_buy_orders"` — 6 total, 5 passed, 1 MySQL-only skipped, 92 assertions. Full SQLite `cd server; php artisan test --compact` — 60 total, 52 passed, 8 MySQL-only skipped, 632 assertions, 0 failed.
- Guarded isolated MySQL `terraverse_codex_test` focused proposal/reviewer/appeal/eleven-migration rollback filter — 10 passed, 171 assertions. Full guarded MySQL `cd server; php artisan test --compact` with isolated connection variables — 60 passed, 710 assertions, 0 failed. This resolves the previous full MySQL verification gap after appeal-decider scoping.
- `cd server; php vendor/bin/pint --test --format agent` — passed. `cd server; php artisan migrate --force` applied the additive proposal-approver role migration to local SQLite without assigning a user role. `git diff --check` passed; pre-push `origin/main` was still the expected `25edda8`.

Next action: actor-authenticated production role administration, governed enforcement and reversible release, notification delivery, linked-account/ring detection and wheat-specific calibration before player order routes. Continue market-scale stress, offline economy and Milestone C. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, scoped market appeal decision permission

Branch: `main`; feature commit: `16b1c4c` (`Scope market appeal decisions to a separate role`), based on verified remote commit `f4d75de84da867cef4cb0462189a15ee28cdc7e0` (`Record appeal verdict rules and verification`). The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify final documentation commit, remote head and clean tree before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added a separate `market_appeal_decider` role, granted to no account by migration, and `market:appeal-decide` bearer ability. Appeal decisions now require both current reviewer and appeal-decider roles and the dedicated ability; the service rechecks the roles under the user lock. The local-only role command accepts a whitelisted `--role` and records grant/revoke events. New login tokens receive the decision ability only when both roles are present. No active block, player order, TG, inventory, payment or withdrawal mutation was added. No local user received either role.

Files changed: `server/database/migrations/2026_12_21_100000_add_market_appeal_decider_role.php`, `server/app/Economy/{MarketReviewerRoles,MarketReviewAppeals}.php`, `server/app/Http/Controllers/{AuthController,MarketReviewAppealController}.php`, `server/routes/console.php`, `server/tests/Feature/{MarketReviewApiTest,MarketReviewAppealApiTest,MySqlMarketConcurrencyTest}.php`, `CHANGELOG.md` and shared API, architecture, database, decisions, game rules, security, testing and handoff docs. No dependency or player order route was added.

Verification on this machine:

- Focused SQLite `cd server; php artisan test --compact --filter="MarketReviewAppealApiTest|MarketReviewApiTest|test_capacity_migration_backfills_existing_open_buy_orders"` — 7 total, 6 passed, 1 MySQL-only skipped, 122 assertions. Full SQLite `cd server; php artisan test --compact` — 59 total, 51 passed, 8 MySQL-only skipped, 621 assertions, 0 failed.
- Guarded isolated MySQL `terraverse_codex_test` focused same filter — 7 passed, 125 assertions. The full guarded MySQL rerun stalled without output for several minutes during heavy local process load and only our test process was stopped; it is **not verified** for this slice. The previous slice's full guarded MySQL run passed 57 tests, 682 assertions before these role changes. The current focused MySQL tests cover the changed role, login, verdict and ten-migration rollback paths.
- `cd server; php vendor/bin/pint --test --format agent` — passed. `cd server; php artisan migrate --force` applied the additive appeal-decider role migration to local SQLite without assigning a user role. `git diff --check` passed. A redundant read-only `migrate:status` command stalled under load and was stopped; migration output already confirmed application.

Next action: authenticated production role administration, a separately scoped proposal approver, governed enforcement/release and notification delivery before any active trade block. Continue hidden-account/ring detection, market-scale stress, offline economy and Milestone C. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, independent market appeal verdicts

Branch: `main`; feature commit: `d0d0435` (`Add independent market appeal verdicts`), based on verified remote commit `287b5208b4381c711597ee29dce6d5bd5cdf0e7f` (`Record appeal intake verification`). The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify final documentation commit and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added accepted/denied appeal verdicts by a current scoped reviewer who is not the appellant, proposal maker or checker. Reviewer ID, bounded reason and decision time are recorded on the appeal; exact replay is idempotent and changed replays conflict. Acceptance atomically withdraws the recommendation and closes any companion pending appeals with an explanatory outcome; denial leaves the recommendation approved. The account-scoped notice feed now shows approved and withdrawn recommendations plus only the caller's own appeal outcome. No active trade block, player order, TG, inventory, payment or withdrawal mutation was added. No local user received a reviewer role.

Files changed: `server/database/migrations/2026_12_21_090000_add_market_appeal_decisions.php`, `server/app/Economy/{MarketReviewAppeals,MarketBlockProposals}.php`, `server/app/Http/Controllers/{MarketReviewAppealController,MarketBlockProposalController}.php`, `server/routes/api.php`, `server/tests/Feature/{MarketReviewAppealApiTest,MySqlMarketConcurrencyTest}.php`, `CHANGELOG.md`, root/server READMEs and shared docs API, architecture, database, decisions, game rules, security, testing and handoff files. No dependency or player order route was added.

Verification on this machine:

- Focused SQLite `cd server; php artisan test --compact --filter="MarketReviewAppealApiTest|MarketBlockProposalApiTest"` — 5 passed, 104 assertions. Full default SQLite `cd server; php artisan test --compact` — 57 total, 49 passed, 8 MySQL-only skipped, 604 assertions, 0 failed.
- Guarded isolated MySQL `terraverse_codex_test` focused verdict/proposal/nine-migration legacy rollback — 6 passed, 107 assertions. First full guarded MySQL run — 57 total, 55 passed, 2 process-test failures when child ready files missed the fixed 15-second harness deadline under machine load. The two affected tests passed on focused retry (2 passed, 21 assertions). A second full run stalled for several minutes without output and only our test process was stopped. The test-only child ready deadline was raised to 45 seconds and process timeout to 90 seconds; focused rerun passed (6 tests, 93 assertions), followed by a full guarded MySQL pass (57 tests, 682 assertions, 0 failed).
- `cd server; php vendor/bin/pint --test --format agent` — passed after the test helper change. `php artisan route:list --path=api/admin/market/review-appeals --json` listed the read and decision routes with Sanctum authentication and respective 30/minute and 5/minute throttles. Local `php artisan config:show database.default` returned SQLite; `php artisan migrate:status` showed only the appeal-decision migration pending; `php artisan migrate --force` applied it. No local reviewer role was granted.

Next action: separately scoped production reviewer roles and reversible enforcement/release controls before any active trade block. Continue hidden-account/ring detection, market-scale stress, offline economy and Milestone C. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, player notice and appeal intake

Branch: `main`; last verified feature commit: `a588c0e` (`Add player market review notices and appeal intake`), based on starting verified remote commit `32bcf3606ae66532cdba458df3292e10a0eea0be` (`Record proposal retry verification`). The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify the final documentation commit and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added a pull-based `GET /api/market/review-notices` for approved review recommendations, visible only to either involved account with a real `game:read` bearer token. It returns a generic message, proposal ID/time and the caller's own appeal status, without counterpart IDs, evidence or reviewer reasons. `POST /api/market/review-notices/{proposal}/appeal` accepts one bounded Unicode explanation per affected account with a real `game:play` token; exact replay is idempotent, conflicting retry returns 409, and outsiders/non-approved proposals return 404. `GET /api/admin/market/review-appeals` lets current scoped reviewers inspect pending appeals. No verdict, notification delivery, active block, player order, wallet, payment or withdrawal action was added. No local user received a reviewer role.

Files changed: `server/database/migrations/2026_12_21_080000_create_market_review_appeals.php`, `server/app/Economy/MarketReviewAppeals.php`, `server/app/Http/Controllers/MarketReviewAppealController.php`, `server/routes/api.php`, `server/tests/Feature/{MarketReviewAppealApiTest,MySqlMarketConcurrencyTest}.php`, `CHANGELOG.md`, root/server READMEs and shared docs API, architecture, database, decisions, game rules, security, testing and handoff files. No dependency change.

Verification on this machine:

- Initial focused `cd server; php artisan test --compact --filter="MarketReviewAppealApiTest|MarketBlockProposalApiTest"` on SQLite — 3 passed, 69 assertions. Full default SQLite `cd server; php artisan test --compact` — 55 total, 47 passed, 8 MySQL-only skipped, 569 assertions, 0 failed.
- Guarded isolated MySQL `terraverse_codex_test` focused appeal/proposal/eight-migration legacy rollback — 4 passed, 72 assertions. Full guarded MySQL `cd server; php artisan test --compact` — 55 passed, 647 assertions, 0 failed.
- After the final appeal replay and non-approved-notice guard, focused `MarketReviewAppealApiTest` — 1 passed, 35 assertions on SQLite and 1 passed, 35 assertions on isolated MySQL. `cd server; php vendor/bin/pint --test --format agent` — passed.
- `composer show --direct` confirmed Laravel 13.48.0 and Sanctum 4.5.0. Local `php artisan config:show database.default` returned SQLite; `php artisan migrate:status` showed only the appeal migration pending; `php artisan migrate --force` applied it. The initial two-package `composer show` syntax failed, then the supported direct-dependencies command passed.
- `php artisan route:list --path=api --except-vendor` — 21 routes, including the player notice/appeal and reviewer appeal queue; no player order or active block route. Local appeal migration is now batch 12.

Next action: design appeal verdicts with independent reviewer rules and player-visible outcomes, then authenticated production role management and governed enforcement/release before any active trade block. Continue hidden-account/ring detection, market-scale stress, offline economy and Milestone C. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, two-reviewer block proposal records

Branch: `main`; last verified feature commit: `9749137` (`Keep block proposal retries idempotent`), following `043b979` (`Record two-reviewer market block proposals`) and starting verified remote commit `4ddabd99a49b8d6a992237f08a06f3ad32e2bf2a` (`Record reviewer evidence verification`). The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify the final documentation commit and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added evidence-bound `market_block_proposals` with one proposal per case/evidence hash, proposer ID/reason, checker ID/reason, decision time and pending/approved/rejected state. Three scoped reviewer API routes create, list and decide proposals. Exact replay remains idempotent even after the case gains new evidence; the checker must be a different current reviewer account; stale new proposals, already blocked pairs and conflicting decisions are rejected. A pending or approved proposal prevents dismissal for its evidence snapshot; rejection permits dismissal. **Approval is a recorded recommendation only.** There is no write to `market_trade_blocks`, no player notice/appeal, and no change to matching, TG, inventory, payments or withdrawals. No account received a reviewer role in local data.

Files changed: `server/database/migrations/2026_12_21_070000_create_market_block_proposals.php`, `server/app/Economy/{MarketBlockProposals,MarketReviewService}.php`, `server/app/Http/Controllers/{MarketBlockProposalController,MarketReviewController}.php`, `server/routes/api.php`, `server/tests/Feature/{MarketBlockProposalApiTest,MySqlMarketConcurrencyTest}.php`, `CHANGELOG.md`, root/server READMEs and shared docs API, architecture, database, decisions, game rules, security, testing and handoff files. No dependency or player order route was added.

Verification on this machine:

- Focused SQLite `cd server; php artisan test --compact --filter="MarketBlockProposalApiTest|MarketReviewApiTest|MarketReviewServiceTest"` — 4 passed, 123 assertions. Full SQLite `cd server; php artisan test --compact` — 54 total, 46 passed, 8 MySQL-only skipped, 533 assertions, 0 failed.
- Guarded isolated MySQL `terraverse_codex_test` focused proposal/review/legacy rollback — 5 passed, 126 assertions. Full guarded MySQL `cd server; php artisan test --compact` — 54 passed, 612 assertions, 0 failed.
- `cd server; php vendor/bin/pint --test --format agent` — passed after formatting two new files. `php artisan route:list --path=api --except-vendor` — 18 routes with three proposal routes and no player order or active block endpoint.
- Local `php artisan config:show database.default` returned SQLite; `php artisan migrate:status` showed only the proposal migration pending; `php artisan migrate --force` applied it as batch 11. No local reviewer role was granted.
- Follow-up exact-replay regression after evidence refresh: focused `MarketBlockProposalApiTest` passed 2 tests, 35 assertions on both SQLite and isolated MySQL; Pint passed again. No schema or route change in this correction.

Next action: implement player notice/appeal, separately scoped production role administration, and governed block enforcement/release before any active account action. Then continue hidden-account/ring detection, market-scale stress, offline economy and Milestone C. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, reviewer fill evidence drill-down

Branch: `main`; last verified feature commit: `3df2e8a` (`Add reviewer-only wheat fill evidence`), based on starting verified remote commit `0f279938935901eb05edb32a37a8997e2081ab88` (`Record reviewer workflow verification`). The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify the final documentation commit and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added `GET /api/admin/market/review-cases/{case}/evidence` for current `market_reviewer` accounts with a real `market:review` bearer token. It reads actual settled wheat fills from the captured UTC scan period and pair, capped by the event's last fill ID. Pages are limited to 100 rows; continuation requires `beforeId` and the returned `evidenceHash`, allowing review of the same historical snapshot after a later scan. It exposes buyer/seller/order IDs, quantities and TG amounts only to the reviewer route. No block, penalty, trade, wallet, payment or withdrawal action was added. No local user received the reviewer role.

Files changed: `server/app/Economy/MarketReviewService.php`, `server/app/Http/Controllers/MarketReviewController.php`, `server/routes/api.php`, `server/tests/Feature/{MarketReviewApiTest,MarketReviewServiceTest}.php`, `CHANGELOG.md`, root/server READMEs, and shared `docs/` API, architecture, decisions, security, testing and handoff files. No migration or dependency change.

Verification on this machine:

- Focused `cd server; php artisan test --compact --filter="MarketReviewApiTest|MarketReviewServiceTest"` — 2 passed, 90 assertions on default SQLite and 2 passed, 90 assertions on isolated guarded MySQL `terraverse_codex_test`.
- Full default SQLite `cd server; php artisan test --compact` — 52 total, 44 passed, 8 MySQL-only skipped, 500 assertions, 0 failed. The prior commit's full guarded MySQL suite passed 52/52, 549 assertions; a full MySQL suite was not rerun for this read-only slice.
- `cd server; php vendor/bin/pint --test --format agent` — passed. `php artisan route:list --path=api --except-vendor` — 15 routes, including the new read-only evidence route and no player order or block mutation route.

Next action: add reviewed block proposals with two-person approval and appeals before any enforcement. Then build authenticated production role management, hidden-account/ring detection, market-scale benchmarks, offline economy and Milestone C. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, narrow market reviewer decisions

Branch: `main`; last verified feature commit: `c4ad62a` (`Add scoped market reviewer dismissal workflow`), based on `81540d1daf31729f8244500a6385d2a475529923` (`Record market review verification`). The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify the final documentation commit and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added a narrow `market_reviewer` DB role, local/testing-only role grant/revoke command with reason events, and a `market:review` ability on new reviewer login tokens. `GET /api/admin/market/review-cases` and reasoned `POST /api/admin/market/review-cases/{case}/dismiss` require both a real scoped Sanctum bearer token and current reviewer role. Dismissals record actor/reason/evidence hash once; exact replay is idempotent, and a new fill reopens a dismissed case for review. The dismissal transaction locks the reviewer user row and checks the current role, so concurrent revocation is serialized with the decision. Role revocation blocks existing review tokens immediately. No account was granted the role on local data. There is no block approval, appeal, payment or withdrawal action.

Files changed: `server/database/migrations/2026_12_21_060000_create_market_reviewer_roles.php`, `server/app/Economy/{MarketReviewerRoles,MarketReviewService}.php`, `server/app/Http/Controllers/{AuthController,MarketReviewController}.php`, `server/routes/{api,console}.php`, `server/tests/Feature/{MarketReviewApiTest,MarketReviewServiceTest,MySqlMarketConcurrencyTest}.php`, `CHANGELOG.md`, `README.md`, `server/README.md`, and shared `docs/` API, architecture, database, decisions, rules, security, testing and handoff files. No dependency or player order route was added.

Verification on this machine:

- `cd server; php artisan test --compact` on default SQLite — 52 total, 44 passed, 8 MySQL-only skipped, 471 assertions, 0 failed.
- Guarded isolated `terraverse_codex_test` MySQL focused reviewer API, review service and six-migration legacy backfill test — 3 passed, 64 assertions. Full MySQL suite before final role-lock fix — 52 passed, 549 assertions, 0 failed. Focused reviewer API/service after the fix — 2 passed, 62 assertions on MySQL and 2 passed, 62 assertions on SQLite.
- `cd server; php vendor/bin/pint --test --format agent` — passed after applying formatter to three files. The initial focused test found a global PHP import warning; after fixing it, the auth flow's sixth mutation request hit the production throttle. The test now disables throttle middleware only within that authorization/decision test; no production rate limit changed. The focused reviewer API test passed with 27 assertions.
- `php artisan route:list --path=api --except-vendor` — 14 routes, including the two reviewer routes and no player order or block mutation route. Local unauthenticated `GET /api/admin/market/review-cases` returned 401 and `/up` returned 200.
- Local `php artisan config:show database.default` returned SQLite; `php artisan migrate:status` showed only the reviewer-role migration pending; `php artisan migrate --force` applied it without assigning a user role.

Next action: add fill-level reviewer evidence, maker-checker block proposals/approval, appeals and authenticated production role management before enforcement. Then continue hidden-account/ring detection, lock stress, offline economy, and Milestone C. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, persisted wheat review evidence

Branch: `main`; last verified feature commit: `1f67997597e72cbaa95b9fa01ee2ccf1cd74ccc2` (`Persist wheat market review evidence`), based on `02ae3bc6268c6ce931eca65db75fb503c0728734`. The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify the final documentation commit and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added `market_review_cases` and `market_review_events` with one case per unordered trading pair and one event per distinct evidence snapshot. Refactored the operator monitor so an hourly `market:scan-wheat --days=7` can persist all repeated or two-way pair signals, not just the top 20 displayed by the report. Same-evidence rescans are idempotent; new fills refresh the case and append evidence. `market:review-cases --limit=20` lists open cases locally. The scanner requires an operating Laravel scheduler; no runner is deployed. Cases do not block trading, change TG or reach a player API. There are no reviewer decisions or appeals yet. Real payments and withdrawals remain disabled.

Files changed: `server/app/Economy/{WheatMarketMonitor,MarketReviewService}.php`, `server/database/migrations/2026_12_21_050000_create_market_review_cases.php`, `server/routes/console.php`, `server/tests/Feature/{MarketReviewServiceTest,MySqlMarketConcurrencyTest}.php`, `CHANGELOG.md`, `README.md`, `server/README.md`, and shared `docs/` API, architecture, database, decisions, rules, security, testing and handoff files. No dependency or player-facing market route was added.

Verification on this machine:

- Focused `php artisan test --compact --filter="MarketReviewServiceTest|MarketMonitorCommandTest"` on SQLite — 2 passed, 38 assertions.
- Default SQLite full `cd server; php artisan test --compact` — 51 total, 43 passed, 8 MySQL-only skipped, 435 assertions, 0 failed.
- Isolated guarded `terraverse_codex_test` MySQL focused review/monitor/legacy migration rollback — 3 passed, 41 assertions. Full MySQL suite — 51 passed, 514 assertions, 0 failed.
- `cd server; php vendor/bin/pint --test --format agent` — passed. `php artisan schedule:list -vvv` showed minute production completion and hourly `market:scan-wheat --days=7`.
- Local SQLite `php artisan migrate:status` showed only review-case migration pending; `php artisan migrate --force` applied it. The read-only `php artisan market:review-cases --limit=20` returned `[]`, and local API `/up` returned 200. Some initial verification commands waited under heavy unrelated PHP/Pest/PHPStan load; only our stalled commands were stopped, then the SQLite suite and schedule listing passed on retry.

Next action: build role-restricted reviewer decisions, evidence inspection, appeal and audited block management before any enforcement. Add hidden-link/circular-ring detection and stress tests, then complete remaining Milestone B rules. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, reproducible wheat band proxy benchmark

Branch: `main`; last verified feature commit: `03cfa906cabfa8128162f586a1bb6a92fae8184d` (`Benchmark wheat limits against seeded scenarios`), based on `8bb309a3f6bce152e97eb6dfdc38d219a4d95532`. The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify the final documentation commit and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added local `market:export-wheat-rules` to output current Laravel wheat limits and `npm run calibrate:market` to run a fixed, seeded Node agriculture-sector proxy matrix against them. The matrix covers seven scenarios, 100/1,000/10,000/100,000 simulated players, seeds 1/7/42 and 12 months (84 runs, 1,008 agriculture monthly observations). The reference prices with sales ranged from 5 to 49 TG; zero were outside the current 1–200 TG wheat order band. All 1,008 observations had modeled sales. This compares two early designs, not actual wheat trades or a validated product price. No `market-3` bound, player order route, real payment or withdrawal changed.

Files changed: `src/market-calibration.js`, `scripts/calibrate-wheat-market.js`, `test/market-calibration.test.js`, `package.json`, `server/routes/console.php`, `server/tests/Feature/MarketRulesApiTest.php`, `README.md`, `server/README.md`, `CHANGELOG.md`, and shared `docs/` decisions, game rules, testing, known issues, next tasks and progress files. No dependency or schema change.

Verification on this machine:

- `npm test` — 15 passed, 0 failed; `npm run typecheck` — passed after correcting the calibration matrix month type.
- `npm run calibrate:market --silent` — read current `market-3` rules, ran 84 scenarios and reported 1,008 observations with zero outside the 1–200 TG band. Full report range: baseline 5–16, no-revenue 5–16, demand-spike 5–27, agriculture-oversupply 5–16, logistics-shortage 5–16, inactivity 5–49 and revenue-decline 5–16 TG.
- `cd server; php artisan test --compact` on default in-memory SQLite — 50 total, 42 passed, 8 MySQL-only skipped, 410 assertions, 0 failed. Focused `MarketRulesApiTest` on isolated guarded `terraverse_codex_test` MySQL — 2 passed, 18 assertions.
- `cd server; php vendor/bin/pint --test --format agent` — passed.

Next action: collect wheat-specific input costs, genuine player demand and settled-fill distributions before adjusting the broad market band; then design approved review/block management and automatic related-account/circular-trade detection. The proxy report must never change live rules automatically. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, settled wheat history and manual review signals

Branch: `main`; last verified feature commit: `125d32c34140ac6ae2b3c3ab47b90e2fac9c60b9` (`Add settled wheat history and review signals`), based on `b0232fa211ca98d9d1edf5b821fa40a98b5bc2f9`. The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify the final documentation commit and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C is unstarted. Added a read-only `GET /api/market/wheat/history?days=7` route for authenticated `game:read` callers. It returns 1–30 UTC days of daily aggregated settled wheat fills: count, quantity, gross TG, low/high price and integer volume-weighted price. Empty days and NPC depot purchases are excluded, and no player/order IDs are exposed. Added a `created_at` fill index. Added the operator-only `php artisan market:monitor-wheat --days=7` report for repeated or two-way trading pairs. It reports up to 20 pairs with IDs for manual review; it never blocks accounts or alters TG. The player order API, real payments and withdrawals remain disabled.

Files changed: `server/app/Economy/{WheatMarketHistory,WheatMarketMonitor}.php`, `server/app/Http/Controllers/MarketHistoryController.php`, `server/database/migrations/2026_12_21_040000_index_market_fill_history.php`, `server/routes/{api,console}.php`, `server/tests/Feature/{MarketHistoryApiTest,MarketMonitorCommandTest,MySqlMarketConcurrencyTest}.php`, `CHANGELOG.md`, `README.md`, `server/README.md`, and shared `docs/` API, architecture, database, decisions, rules, security, testing and handoff files. No dependency, payment or withdrawal path was added.

Verification on this machine:

- `cd server; php artisan test --compact` on default in-memory SQLite — 49 total, 41 passed, 8 MySQL-only skipped, 405 assertions, 0 failed.
- Same full command with `DB_CONNECTION=mysql`, `DB_DATABASE=terraverse_codex_test` and guarded loopback test credentials — 49 passed, 483 assertions, 0 failed. The first MySQL run exposed a rollback dependency when a composite fill index became the foreign-key index; changed it to an independent `created_at` index, then the focused rollback test and full suite passed.
- Focused `php artisan test --compact --filter="MarketHistoryApiTest|MarketMonitorCommandTest"` after the final monitoring query — 3 passed, 46 assertions on SQLite and 3 passed, 46 assertions on isolated MySQL.
- `cd server; php vendor/bin/pint --test --format agent` — passed. `php artisan route:list --path=api --except-vendor` — 12 routes, with two read-only market routes and no player order mutation route.
- Local SQLite `php artisan migrate:status` showed only the new index pending; `php artisan migrate --force` applied that migration. Local live checks returned 200 for `/up`, 401 for unauthenticated `/api/market/wheat/history`, and 200 for the Node sandbox dashboard. Initial sandboxed PHP test/HTTP attempts hit filesystem/network access limits; the same checks passed with approved local access.

Next action: calibrate the provisional 1–200 TG wheat band against reproducible economy scenarios; design approved review/block management and automatic related-account/circular-trade detection before exposing player orders. Keep manual report signals separate from enforcement. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, published wheat market rules

Branch: `main`; last verified feature commit: `2f08d21893a92e1156bee2dabbac7973f7d43312` (`Publish wheat market order limits`), based on `534b6a22b691637c9294c320fa7383a1797af34e`. The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify the final documentation commit and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C playable world is unstarted. Added an authenticated read-only `GET /api/market/wheat/rules` endpoint backed by shared `WheatMarketRules`. New internal wheat orders must use 1–200 TG/unit and 1–1,000 units/order under version `market-3`. The response also publishes the hourly order limit, virtual sale tax/fee and wheat inventory ceiling. Exact idempotent replay is checked before the new-order rule, so a recorded order can still be retrieved after a later rule change. This is an early adjustable safety band, not an automatic market quote or approved live policy. No player order mutation route, real payment or withdrawal was added. Moved the browser-style unauthenticated 401 regression into a lightweight test; the focused test and full suites now pass after the prior machine-contention delay.

Files changed: `server/app/Economy/{MarketService,WheatMarketRules}.php`, `server/app/Http/Controllers/MarketRulesController.php`, `server/config/game.php`, `server/routes/api.php`, `server/tests/Feature/{MarketRulesApiTest,MarketServiceTest,UnauthenticatedApiTest,AuthApiTest}.php`, `README.md`, `server/README.md`, `CHANGELOG.md`, and shared `docs/` API, rules, decisions, security, testing and handoff files. No dependency, migration or live finance feature was added.

Verification on this machine:

- Default SQLite: `cd server; php artisan test --compact` — 46 total, 38 passed, 8 MySQL-only skipped, 359 assertions, 0 failed.
- Guarded isolated WAMP MySQL `terraverse_codex_test`: `cd server; php artisan test --compact` with `DB_CONNECTION=mysql`, `DB_DATABASE=terraverse_codex_test`, loopback host and local test credentials — 46 passed, 437 assertions, 0 failed.
- Focused `php artisan test --compact --filter="MarketServiceTest|MarketRulesApiTest|UnauthenticatedApiTest"` — 15 passed, 133 assertions after updating the expected invalid-config error; the initial focused run found that test expectation and it was corrected. The isolated unauthenticated test also passed with 2 assertions.
- `cd server; php artisan route:list --path=api --except-vendor` — 11 routes, including only the read-only market rules route.
- Restarted the local API for owner testing: `GET /up` returned 200 and unauthenticated `GET /api/market/wheat/rules` returned 401; the local sandbox returned 200.
- `cd server; php vendor/bin/pint --test --format agent` — passed; `npm run typecheck` — passed; `npm test` — 13 passed, 0 failed.

Next action: calibrate the provisional wheat band against scenarios, add market price history/abuse detection and linked-account review, then broader lock-order and API authorization tests before exposing player orders. Keep developing the authoritative economy before Milestone C. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, local owner-test readiness and API guest response

Branch: `main`; last live-verified code commit: `838154c1eb437d648bad5706792bd91a6672408b` (`Return 401 for unauthenticated API guests`), based on prior remote head `339f2bb678dd966d7b2cb77277f6f3c9fc404252`. The owner previously authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify the final documentation commit, working tree and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C's playable 2D world is unstarted. Started local Node sandbox and Laravel API services for owner testing. A browser-style unauthenticated request to `/api/production/state` exposed a 500 because Laravel tried to redirect to an undefined `login` route. Configured the guest redirect to `null` while preserving API JSON exception rendering, and added a focused regression test. The live endpoint now returns 401. No account, game balance, production job, real payment or withdrawal was created in this smoke test. The user can test the current aggregate dashboard; it is not yet a playable game.

Files changed: `server/bootstrap/app.php`, `server/tests/Feature/AuthApiTest.php`, `CHANGELOG.md`, and shared `docs/{API,DECISIONS,KNOWN_ISSUES,NEXT_TASKS,PROGRESS,TESTING}.md` files. No dependency or production data changed.

Verification on this machine:

- `GET http://127.0.0.1:4173/` — 200. Live `POST /api/simulate` with 100 players, one month, seed 1 and baseline scenario returned `metadata`, `rows` and `audit`.
- `GET http://127.0.0.1:8000/up` — 200. Unauthenticated `GET /api/production/state` without a JSON `Accept` header returned 500 before the fix and 401 after it.
- `cd server; php vendor/bin/pint --test --format agent` — passed.
- `cd server; php artisan test --compact --filter=AuthApiTest`, single-test compact retry and `php vendor/bin/phpunit --filter=AuthApiTest --debug` — stalled during test setup while many unrelated PHP/Pest/PHPStan processes were active; each was stopped. The new regression assertion has **not** passed an automated test yet. The preceding session's full SQLite/MySQL suites passed before this change. Rerun the focused test and full Laravel suites when the machine is idle.

Next action: let the owner try the local aggregate sandbox and gather feedback. Rerun the auth regression and full Laravel suites, then continue market safeguards, operational scheduler work and the first playable 2D slice in milestone order. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, scheduled due wheat settlement

Branch: `main`; last verified code commit: `beba438c31dbb5c86b4539504266805477bc9299` (`Schedule due wheat job completion`), based on prior remote head `be98d23ee3caf1be485f5341c0b4747b0c3407b7`. The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify the final documentation commit, working tree and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C playable world is unstarted. Added `production:complete-due`, a bounded Laravel command registered for every minute in `routes/console.php`. It selects pending jobs after their server ready and retry times and calls the same transactional one-time completion method as the authenticated route. A full-inventory job stays pending and receives a five-minute `next_attempt_at`; never-attempted jobs are scanned first. Manual completion can still succeed earlier if space becomes available. Successful completion clears retry time. Tests cover early rejection, automatic due settlement, one-time credit and capacity retry after a market sale frees space. The schedule is registered, but no persistent schedule runner, Redis queue, offline report or production monitoring has been deployed. Real-money payments and withdrawals remain disabled.

Files changed: `server/app/Economy/WheatProductionService.php`, `server/app/Http/Controllers/ProductionController.php`, `server/database/migrations/2026_12_21_030000_add_production_retry_time.php`, `server/routes/console.php`, `server/tests/Feature/{WheatProductionApiTest,MySqlMarketConcurrencyTest}.php`, `README.md`, `server/README.md`, `CHANGELOG.md` and shared `docs/` architecture, API, database, rules, decisions, deployment, security, testing and handoff files. No dependency, global tool, production database or live service was changed.

Verification on this machine:

- Default SQLite: `cd server; php artisan test --compact` — 43 total, 35 passed, 8 MySQL-only skipped, 336 assertions, 0 failed.
- Guarded isolated WAMP MySQL `terraverse_codex_test`: `cd server; php artisan test --compact` with `DB_CONNECTION=mysql`, `DB_DATABASE=terraverse_codex_test`, loopback host and local test credentials — 43 passed, 414 assertions, 0 failed. The first full run failed only because the legacy migration test rolled back two rather than the now three newest migrations; its rollback step was corrected and the full suite passed on rerun.
- `npm run setup:server` — applied `2026_12_21_030000_add_production_retry_time` to ignored local SQLite; reported ready.
- `cd server; php artisan schedule:list` — showed the every-minute `production:complete-due --limit=100` task.
- `cd server; php vendor/bin/pint --test --format agent` — passed; `npm run typecheck` — passed; `npm test` — 13 passed, 0 failed.

Next action: verify Redis, operate/monitor a persistent schedule runner, add offline reports, and complete the remaining market abuse controls before player order routes. Land/equipment/input-aware production and the 2D client remain unfinished. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, buy-order storage and market safeguards

Branch: `main`; last verified code commit: `8f4d713a6506396843432741fe0eb4656f813efd` (`Reserve buy storage and guard market order velocity`), based on prior remote head `4146a25f92fb2e2d17d7bc1c46a272f10c955775`. The owner authorized normal pushes to `origin` (`https://github.com/waraywarayako/teraverse.git`). Check the final documentation commit ID, working tree and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C playable world is unstarted. Open wheat buy orders now reserve future stock space in `player_inventory.buy_reserved_quantity`. Partial fills move reserved space into held stock; cancellation releases the unfilled space and TG. NPC purchases and timed production completion count those reservations against the same per-player ceiling. The migration backfills existing open buys and refuses to proceed when their claims exceed the configured ceiling. The production state API exposes `buyReservedQuantity`. Added a configurable 100-new-orders-per-player rolling-hour limit; cancelled orders count while exact replay does not. New order placement locks the user row before the first consistent read so simultaneous requests cannot take the same hourly slot. A MySQL race test initially exposed a stale-snapshot missing-account error; moving the user lock ahead of the product read and using a current read if an account is absent resolved it, then the full suite passed. Added internal symmetric trade-block records with a reason; recorded pairs do not match each other. There is no automatic link detection, approved block-management flow, product-specific price control or public player order route. No real payment/withdrawal feature was enabled.

Files changed: `server/app/Economy/{MarketService,MarketTradeBlocks,NpcSupplyService,WheatInventoryCapacity,WheatProductionService}.php`, `server/app/Http/Controllers/ProductionController.php`, `server/config/game.php`, `server/database/migrations/2026_12_21_{010000_reserve_wheat_buy_order_capacity,020000_create_market_trade_blocks}.php`, `server/tests/Feature/{MarketServiceTest,MySqlMarketConcurrencyTest,WheatProductionApiTest}.php`, `server/tests/Support/MarketWorker.php`, `server/README.md`, `CHANGELOG.md` and shared `docs/` architecture, database, rules, API, security, testing and handoff files. No dependencies or live services were changed.

Verification on this machine:

- Default SQLite: `cd server; php artisan test --compact` — 41 total, 33 passed, 8 MySQL-only skipped, 313 assertions, 0 failed.
- Guarded isolated WAMP MySQL `terraverse_codex_test`: `cd server; php artisan test --compact` with `DB_CONNECTION=mysql`, `DB_DATABASE=terraverse_codex_test`, loopback host and local test credentials — 41 passed, 391 assertions, 0 failed. The focused eight-test multi-process/migration suite passed with 79 assertions.
- `npm run setup:server` — applied the two new migrations to ignored local SQLite; reported ready. The migration test rolls back and reapplies those two migrations only inside the dedicated MySQL test schema.
- `cd server; php vendor/bin/pint --test --format agent` — passed.
- `npm run typecheck` — passed without diagnostics; `npm test` — 13 passed, 0 failed.

Next action: build approved related-account/circular-trade detection and block management, product-specific price/abuse controls and broader lock-order tests before exposing player order routes. Then continue Milestone B's 15-minute DEBS and Milestone A's role/CSRF/Redis work. Land, input-aware production and the playable map remain later tasks. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-21 UTC — Codex, wheat inventory ceiling and market cancellation race

Branch: `main`; last verified code commit: `3111e5ec0c62383235a6fb0e72097b715d1d510b` (`Cap wheat inventory and verify market cancellation race`), based on prior remote head `c070d82dcb2dbf08ae80b0d6028a003c72c4a4e4`. The owner previously authorized a normal push to `origin` (`https://github.com/waraywarayako/teraverse.git`). Verify the final documentation commit ID, working tree and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**; Milestone C playable world is unstarted. Added `WheatInventoryCapacity` with a configurable default of 1,000,000 wheat units per player. Production completion, finite NPC purchases and internal market fills call the same rule before crediting stock. Over-capacity transactions roll back their TG, inventory and order/stock effects. A due job remains pending with its worker busy until space is available. The production state API exposes the current capacity. This is a global early ceiling, not plot/warehouse storage or reservation for future buy orders. Added a two-process MySQL test where cancellation of a resting buy races with a matching sell; it accepts either serial outcome and verifies one consistent ledger/inventory result. The player order route remains closed; no real payment/withdrawal feature was enabled.

Files changed: `server/app/Economy/{WheatInventoryCapacity,MarketService,NpcSupplyService,WheatProductionService}.php`, `server/app/Http/Controllers/{ProductionController,SupplyController}.php`, `server/config/game.php`, `server/tests/Feature/{MarketServiceTest,MySqlMarketConcurrencyTest,NpcSupplyApiTest,WheatProductionApiTest}.php`, `server/tests/Support/MarketWorker.php`, `server/README.md`, `CHANGELOG.md`, and shared `docs/` API, architecture, database, rules, security, testing and handoff files. Existing owner work was absent at start and no dependency or migration was added.

Verification on this machine:

- Default SQLite: `cd server; php artisan test --compact` — 34 total, 29 passed, 5 MySQL-only skipped, 276 assertions, 0 failed.
- Isolated WAMP MySQL `terraverse_codex_test`: `cd server; php artisan test --compact` with `DB_CONNECTION=mysql`, `DB_DATABASE=terraverse_codex_test`, loopback host and local test credentials — 34 passed, 329 assertions, 0 failed. Focused concurrency suite: 5 passed, 53 assertions.
- `npm run typecheck` — passed without diagnostics; `npm test` — 13 passed, 0 failed.
- `cd server; php vendor/bin/pint --test --format agent` — passed after formatting `ProductionController.php` with Pint.

Next action: add related-account/circular-trade checks, transparent price/velocity limits and buy-order storage reservation, then broaden market lock-order stress testing before any player order route. Continue land/equipment/input and scheduled production work afterward. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-20 UTC — Codex, server-timed wheat production

Branch: `main`; last verified code commit: `2edf2b4e92ec19f2d4f2e9e078d261d5943f8f8e` (`Add server-timed wheat production jobs`), based on prior remote head `cceba17bc4df4c05381b72362c0ed97dba7ec205`. The owner authorized a normal push to `origin` (`https://github.com/waraywarayako/teraverse.git`). Check the latest commit, working tree and remote head before continuing.

Milestone A foundation and Milestone B Economic Simulation Sandbox remain **in progress**. Added two starter workers per account, including migration backfill for existing accounts, and a server-authoritative `grow-wheat` job. An owned idle worker and 50 simulated starter TG start a 10-minute job producing 100 wheat. The database stores effective cost, output, rules version and ready time. Start requests use a player idempotency key; completion after server time credits inventory and releases the worker only once. The TG cost transfers into a system starter-origin operations account; reward eligibility remains zero. State, start and completion are authenticated API routes. A produced batch settled through the internal market in a backend test. This is an early production slice; land, equipment, inputs, storage limits, weather, automatic completion and the playable 2D world remain unfinished. No real-money route was enabled.

Files changed: `server/app/Economy/WheatProductionService.php`, `server/app/Http/Controllers/{AuthController,ProductionController}.php`, `server/config/game.php`, `server/routes/api.php`, `server/database/migrations/2026_12_20_140000_create_wheat_production_jobs.php`, `server/tests/Feature/{WheatProductionApiTest,MySqlMarketConcurrencyTest}.php`, `server/tests/Support/MarketWorker.php`, `README.md`, `server/README.md`, `CHANGELOG.md` and shared `docs/` API, architecture, database, rules, simulation, treasury, security, testing, deployment and handoff files.

Verification on this machine:

- Default SQLite: `cd server; php artisan test --compact` — 30 total, 26 passed, 4 MySQL-only skipped, 245 assertions, 0 failed.
- Isolated WAMP MySQL `terraverse_codex_test`: `cd server; php artisan test --compact` with `DB_CONNECTION=mysql`, `DB_DATABASE=terraverse_codex_test`, loopback host and local test credentials — 30 passed, 286 assertions, 0 failed. Includes two fresh PHP processes racing to complete one due job; only one inventory credit and one TG cost persist.
- `npm run typecheck` — passed with no diagnostics; `npm test` — 13 passed, 0 failed.
- `cd server; php vendor/bin/pint --test --format agent` — passed.
- `cd server; php artisan migrate --no-interaction -v` — applied the production migration to ignored local SQLite. `npm run setup:server` — `Nothing to migrate` on repeat run.
- `cd server; php artisan route:list --path=api --except-vendor` — ten expected routes; no public player market order route.

Next action: verify market cancellation/fill lock ordering, related-account trade controls and price/abuse limits before player order routes. Then add land/equipment/inputs/capacity and Redis-backed due-job handling. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-20 UTC — Codex, MySQL concurrency and finite NPC wheat supply

Branch: `main`; last verified code commit: `74903ea` (`Add finite NPC wheat supply and MySQL race tests`), based on prior remote head `ab89a5697c23e250d892db3ba3813277d375bb5d`. The owner authorized continued work and a normal push to `origin` (`https://github.com/waraywarayako/teraverse.git`). Check `git log -1`, `git status --short --branch` and `git ls-remote origin refs/heads/main` for the final documentation commit and remote state.

Milestone A and B remain **in progress**. Confirmed local WAMP MySQL 8.4.7 is running and PHP has `pdo_mysql`. Created a new isolated `terraverse_codex_test` database after confirming no TerraVerse database existed; no existing database was reused. Added real multi-process MySQL tests for two buyers competing for one wheat unit, simultaneous replay of one market order, and simultaneous replay of one NPC wheat purchase. The tests require that exact database name and reset only its schema before/after each concurrency case. A first full MySQL run exposed cross-test state from a previously open order/purchase; that test-isolation issue was corrected and the full suite then passed. `MarketService` now returns the original order after a concurrent unique-key race.

Added a finite NPC wheat depot as a server-controlled inventory source: 10,000 initial units at a visible fixed 10 TG/unit, with `GET /api/supply/wheat` and authenticated `POST /api/supply/wheat/purchase`. Purchases require `game:play`, are throttled, capped at 1,000 units/request, idempotent by player key, and atomically move stock, starter TG and player inventory. The destination system account preserves starter origin and eligible TG stays zero. Player market order routes, production jobs, real payments and withdrawals remain absent.

Files changed: `server/app/Economy/{MarketService,NpcSupplyService}.php`, `server/app/Http/Controllers/{AuthController,SupplyController}.php`, `server/routes/api.php`, `server/database/migrations/2026_12_20_130000_create_npc_wheat_supply.php`, `server/tests/{Feature/MySqlMarketConcurrencyTest.php,Feature/NpcSupplyApiTest.php,Support/MarketWorker.php}`, `server/tests/Feature/AuthApiTest.php`, `README.md`, `server/README.md`, `CHANGELOG.md`, and shared architecture/rules/database/API/security/testing/deployment/treasury/handoff docs. No secrets or real finance integrations were added.

Verification on this machine:

- WAMP `mysqladmin --protocol=tcp --host=127.0.0.1 --port=3306 --user=root ping` — `mysqld is alive`; MySQL version command reported 8.4.7. The restricted shell could not reach port 3306, so MySQL commands ran in the elevated local test context.
- MySQL environment pointing only to `terraverse_codex_test`: `cd server; php artisan test --compact` — 24 passed, 212 assertions, 0 failed, including three multi-process concurrency tests. The isolated suite was also repeated during race investigation.
- Default SQLite: `cd server; php artisan test --compact` — 24 total, 21 passed, 3 MySQL-only skipped, 182 assertions, 0 failed.
- `cd server; php vendor/bin/pint --test --format agent` — passed.
- `npm run typecheck` — passed with no diagnostics; `npm test` — 13 passed, 0 failed.
- `npm run setup:server` — applied `2026_12_20_130000_create_npc_wheat_supply` to ignored local SQLite; `cd server; php artisan migrate:status` showed batch 4 `Ran`.
- `cd server; php artisan route:list --path=api --except-vendor` — seven expected auth/wallet/supply routes; no player order route.

Next action: add a real worker/production job that creates wheat under server time and resource limits, then test restart recovery and related-account/circular trade controls before exposing player order routes. Verify Redis when queue work begins. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-20 UTC — Codex, internal market settlement slice

Branch: `main`; last verified code commit: `68ae40b` (`Add atomic internal market settlement`), based on prior remote head `94c16e34f171bf8bd64ca9f6e9c1c62aeaaa24e3`. The owner authorized continued work and a normal push to `origin` (`https://github.com/waraywarayako/teraverse.git`). Check `git log -1`, `git status --short --branch` and `git ls-remote origin refs/heads/main` for the final documentation commit and remote state.

Milestone B remains **in progress**. Added an internal Laravel `MarketService` backed by migrations for wheat, player inventory, buy/sell orders and fills. Buy orders reserve starter-origin TG; sell orders reserve stock. Crossing orders use the seller's ask, refund unused bid reservation, atomically transfer inventory/TG and post configurable 2% virtual sale tax plus 1% market fee. Self-trades are skipped. Partial fills and cancellation release remaining reservations. Player request keys prevent replay with changed terms. The wallet statement now reports available and reserved starter TG; eligible TG remains zero. The market service has no HTTP route and stock currently comes only from test fixtures, so it is not a playable market.

Files changed: `server/app/Economy/{MarketService,TerraGoldLedger}.php`, `server/app/Http/Controllers/AuthController.php`, `server/config/game.php`, `server/database/migrations/2026_12_20_120000_create_market_tables.php`, `server/tests/Feature/MarketServiceTest.php`, `README.md`, `server/README.md`, `CHANGELOG.md`, and the shared `docs/{API,ARCHITECTURE,DATABASE,DECISIONS,DEPLOYMENT,GAME_RULES,KNOWN_ISSUES,NEXT_TASKS,PROGRESS,SECURITY,TESTING,TREASURY}.md` files.

Verification on this machine:

- `cd server; php artisan test --compact` — 17 passed, 144 assertions, 0 failed. Earlier focused `php artisan test --compact --filter=MarketServiceTest` — 7 passed, 63 assertions before adding the opposite-arrival-order test.
- `cd server; php vendor/bin/pint --test --format agent` — passed.
- `npm run typecheck` — passed with no diagnostics.
- `npm test` — 13 passed, 0 failed.
- `npm run setup:server` — applied `2026_12_20_120000_create_market_tables` to ignored local SQLite and reported ready; no production database was touched.
- `cd server; php artisan migrate:status` — market migration shown as batch 3, `Ran`.
- `git diff --check` — no whitespace errors before staging.

Next action: add a genuine production/inventory source and verify order transaction concurrency, replay and restart behavior on MySQL before opening authenticated order routes. Add related-account/circular-trade checks and persistent audit/config controls. Preserve zero eligibility and disabled real payment/withdrawal flags. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-20 UTC — Codex, typed foundation and starter TG ledger

Branch: `main`; last verified code commit: `2010fd6` (`Add typed sandbox contracts and capped starter ledger API`), based on prior remote head `ef3eb00509e498e7ba5ee88858a230481c7217bd`. The owner authorized a normal push to `origin` (`https://github.com/waraywarayako/teraverse.git`). Check `git log -1`, `git status --short --branch` and `git ls-remote origin refs/heads/main` for the final documentation commit and remote state.

Milestone A is substantially advanced but **in progress**. Added project-local TypeScript 7.1.2 and Node types 24.19.5, shared contracts, and `allowJs`/`checkJs` validation of the existing Node sandbox. Added a separate Laravel 13.48.0/Sanctum 4.5.0 API foundation with hashed account registration/login, limited 30-day bearer tokens, profile and per-token logout, JSON validation and auth throttling. `npm run setup:server` prepares ignored local SQLite and runs migrations. MySQL and Redis remain unverified for the target stack.

Milestone B remains **in progress**. Laravel registration now atomically issues 100,000 starter TG through a capped, idempotent double-entry ledger with origin tracking and zero eligibility. A protected wallet statement shows only the authenticated player's balance and postings; reconciliation detects account/posting mismatches. A cap-exhausted registration rolls back. No real payment, withdrawal, trading or conversion route was added. The existing Node economic sandbox remains a separate, working design tool.

Files added or changed: root `package.json`/`package-lock.json`, `tsconfig.json`, `types/`, checked `src/` modules, `scripts/setup-server.js`, `server/` Laravel scaffold/API/migrations/tests, `.gitignore`, `README.md`, `CHANGELOG.md`, and the shared `docs/` architecture, rules, database, treasury, API, security, testing, deployment and handoff documents. Project-local `.env`, SQLite, `vendor/`, `node_modules/` and Composer cache are ignored.

Verification on this machine:

- `npm run check:env` — Node 24.22.1, npm 11.19.1, Git 2.55.0, PHP 8.4.15, Composer 2.10.2; MySQL and Redis CLIs absent from PATH.
- `npm run typecheck` — passed with no diagnostics.
- `npm test` — 13 passed, 0 failed, including deterministic 100,000-player/12-month aggregate simulation.
- `cd server; php artisan test --compact` — 9 passed, 72 assertions, 0 failed on in-memory SQLite. Tests cover auth, capped starter issuance, rollback/idempotency/reconciliation, and user-scoped wallet statements.
- `cd server; php vendor/bin/pint --test --format agent` — passed.
- `cd server; php artisan route:list --path=api --except-vendor` — five expected auth/wallet routes.
- `npm run setup:server` — passed on repeat run; `Nothing to migrate`.

Next action: implement server-authoritative market orders, inventory reservation and zero-sum settlement in one transaction with replay/concurrency tests. Preserve origin/eligibility rules. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-20 UTC — GitHub sync

The owner completed Git Credential Manager device sign-in for `waraywarayako`. `git -c credential.username=waraywarayako push -u origin main` succeeded without force and created remote `main`. A subsequent `git ls-remote origin refs/heads/main` and `git rev-parse HEAD` both returned `575909c5f9ff3239661e5111cd3dfffb8a483b2c`; `git status --short --branch` showed clean `main...origin/main`. This is the verified head before this documentation-only handoff update. No deployment occurred.

## 2026-12-20 UTC — Codex, DEBS balancing continuation

Branch: `main`. Last verified code commit: `b5bdb00` (`Add budgeted SOE cooldown and decision audit`); prior comparison code commit `450780f`. `origin` remains `https://github.com/waraywarayako/teraverse.git`. The remote `main` branch was still absent on the latest `git ls-remote` check. Push remains blocked by missing Git Credential Manager authentication for an account with write access.

Milestone B remains **in progress**. Added configurable one-month SOE cooldown and 25-unit activation/deactivation buffers, planner state across aggregate months, logged activation/scale-down decisions and a hard budget-forced shutdown override. The local dashboard now exposes these controls and shows final-month decisions. Real payments/withdrawals remain disabled. The monthly aggregate planner still does not model SOE contracts, inventory, market orders, or the concept's 15-minute cycle.

Files changed: `src/config.js`, `src/simulation.js`, `public/index.html`, `test/soe.test.js`, `README.md`, `CHANGELOG.md`, `docs/{API,GAME_RULES,SIMULATION,TESTING}.md`, and the four shared handoff files.

Verification:

- `npm test` — 13 passed, 0 failed; new tests cover activation threshold, cooldown, and a funding shortage that overrides cooldown without a negative SOE budget. The suite also runs a deterministic 100,000-player, 12-month case.
- `node --check src/simulation.js` — passed with no output.
- Inline dashboard `<script>` extracted from `public/index.html` and piped to `node --check` — passed with no output.
- `git diff --cached --check` before commit `b5bdb00` — no whitespace errors.
- `git ls-remote origin refs/heads/main` — exit 0, no remote branch returned. `git push -u origin main` with prompts disabled — failed because no GitHub username credential was available. A previously stored credential for `waraikobuot` returned HTTP 403 for this repository; it was not reused. A tool-launched device sign-in produced no code/output and was stopped. No remote history was changed.

Next action: have the owner complete Git Credential Manager device sign-in for an account with write access, then retry the authorized non-force push and verify the remote head. Continue Milestone A typed contracts/authenticated persistence foundation, then Milestone B SOE orders and finer simulation intervals. See `NEXT_TASKS.md` and `KNOWN_ISSUES.md`.

## 2026-12-20 UTC — Codex, Economic Simulation Sandbox continuation

Branch: `main`. Last verified code commit: `450780f` (`Add sandbox scenario comparisons`). `origin` is `https://github.com/waraywarayako/teraverse.git`. The remote was empty when checked with `git ls-remote`. Push was authorized by the owner but is currently blocked because Git Credential Manager has no usable GitHub credential for this repository; the owner is completing device sign-in. No force push was attempted.

Milestone B remains **in progress**. Added same-seed, same-population/month baseline comparisons in `src/comparison.js`, `POST /api/compare`, the local dashboard and the CLI. The report contains baseline/variant/delta per month and full variant state. Added `inactivity` and `revenue-decline` stress presets, `config/sandbox-quote-demo.json`, and comparison CSV export. No real-money feature was enabled. Milestone A production authentication/database/types and Milestone C playable world remain unstarted or incomplete as described below.

Files changed: `src/{simulation,comparison,server,cli}.js`, `public/index.html`, `config/sandbox-quote-demo.json`, `test/{comparison,cli,server}.test.js`, `README.md`, `CHANGELOG.md`, `docs/{API,GAME_RULES,SIMULATION,TESTING}.md`, and the four shared handoff files.

Verification:

- `npm test` — 11 tests passed, 0 failed, including baseline determinism, stress effects, CLI CSV and comparison HTTP API.
- `node src/cli.js --players 100000 --months 12 --seed 17 --scenario inactivity --compare baseline --format csv | Measure-Object -Line -Character` — completed, 13 lines and 2,869 characters.
- `node src/cli.js --players 100 --months 3 --seed 4 --scenario revenue-decline --config config/sandbox-quote-demo.json --compare baseline --format csv` — completed with a header and three monthly rows; variant cash pool increased while baseline stayed at zero.
- Inline dashboard `<script>` extracted from `public/index.html` and piped to `node --check` — no syntax error.
- `git diff --cached --check` — no whitespace errors before commit `450780f`.
- `git push -u origin main` — first attempt did not complete and was stopped; retry with interactive prompts disabled failed: `could not read Username for 'https://github.com'`. The owner was asked to sign in through Git Credential Manager.

Next action: retry the authorized push after Git Credential Manager device sign-in, without forcing or overwriting remote history. Continue the highest priority unfinished foundation work (typed contracts, authenticated persistent API), then deepen sandbox interval/transaction mechanics and stress coverage. Keep the dashboard local until authentication exists.

## 2026-12-20 UTC — Codex

Branch: `main`. Last verified code commit: `88f3d96` (`Harden sandbox finance and issuance limits`), following initial commit `b779480`. Initial workspace had only the supplied design/starter files and no Git repository or prior code. Git was initialized locally; no remote is configured and nothing was pushed.

Status: Milestone A foundation **in progress**; Milestone B economic sandbox **in progress**. Neither milestone is complete. Implemented a dependency-free, loopback-only Node aggregate simulation with eight industries, seeded activity, finite NPC/SOE TG budgets, configurable bounded pricing, order matching, taxes, operating reserve candidates, zero-sum TG ledger, simulated cash treasury, JSON/CSV CLI export and a working local dashboard backed by the engine. All real-payment/withdrawal flags are rejected. The original concept, DOCX and embedded map asset were read; the embedded image hashes exactly match `docs/assets/World_Map_Concept.png`. No conflicting implementation rule was found.

Files added: `.env.example`, `.gitattributes`, `.gitignore`, `package.json`, `README.md`, `CHANGELOG.md`, `scripts/check-env.js`, `src/{config,economy,ledger,finance,simulation,cli,server}.js`, `public/index.html`, `test/{economy,server}.test.js`, and architecture/rules/schema/simulation/treasury/API/security/testing/deployment docs. The original starter files were preserved.

Verification on this machine:

- `npm run check:env` — Node 24.22.1, npm 11.19.1, Git 2.55.0, PHP 8.4.15, Composer 2.10.2; MySQL CLI and Redis unavailable on PATH. `tsc` was unavailable. WAMP has a MySQL directory, but a running database was not verified.
- `npm test` — 8 tests passed, 0 failed. Includes deterministic 100,000-player/12-month simulation and in-process HTTP API check.
- `npm run simulate -- --players 100 --months 1 --seed 1 --format csv` — produced eight industry rows with varying prices, SOEs, sales and shortages.
- `npm run simulate -- --players 1000 --months 3 --seed 7 --scenario no-revenue --format csv` — produced 24 industry rows; no cash rewards were allocated.
- `npm run simulate -- --players 100000 --months 12 --seed 9 --scenario demand-spike --format json | Measure-Object -Line -Character` — completed, 3,377 lines and 98,023 characters of output after the guardrail commit.
- `node --check src/simulation.js; node --check src/server.js; node --check src/ledger.js; node --check src/finance.js` — all parsed without output/errors.
- `git diff --cached --check` — no whitespace errors before the initial commit.
- `npm run sandbox` — reported listening on `127.0.0.1:4173`. A separate tool shell could not connect to that process; in-process HTTP integration test passed. This appears to be session network isolation and remains unverified for a normal desktop browser.

No TypeScript typecheck, client build, database integration, production authentication, UI browser test, mobile benchmark, or deployment test has run. Next action: complete Milestone A's typed contracts and authentication/persistence foundation without exposing the local sandbox publicly; then continue Milestone B with transactional market/ledger integration and more stress scenarios.
