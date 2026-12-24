# TerraVerse — Claude Code handoff

Read `AGENTS.md` and `docs/TERRAVERSE_GAME_CONCEPT.md` completely before work. Review the Word companion and `docs/assets/` for visual context. Then read `docs/PROGRESS.md`, `docs/NEXT_TASKS.md`, `docs/DECISIONS.md`, `docs/KNOWN_ISSUES.md`, inspect Git status and recent commits, and follow `server/AGENTS.md` for Laravel changes. The handoff docs are the current record if this snapshot becomes stale.

## Verified starting point (2026-12-22)

- The last verified implementation handoff was `2e8d60e` (`Record paid rent activity handoff`), with `main` clean and synced then. Verify the current `HEAD`, `origin/main` and working tree before editing. Preserve any later work; do not restart or duplicate modules.
- Milestones A and B are in progress. The Node dashboard is an aggregate Economic Simulation Sandbox. Laravel 13 is the server-authoritative game backend. `/play` is a local browser tester with a small Canvas farm, moving worker sprites, finite seed purchase, wheat jobs, rent renewal and virtual TG. The full Phaser/Vue playable client has not started. Finish and verify the web game before desktop or mobile packaging.
- The latest read-only `market:calibrate-wheat` report includes cost scenarios and aggregate `paidRentActivity` from up to 500 completed paid rent terms. This sample does not set prices. Tool wear, actual labor costs, representative demand and production administrator bootstrap remain unfinished.
- 2026-12-24 (Claude Code): wheat jobs now post a versioned 2 TG tool-upkeep / 3 TG labor split inside the unchanged 45 TG operations charge and count hand-hoe uses. Latest verification: SQLite 90 passed, 13 MySQL-only skips, 1,293 assertions; isolated `terraverse_codex_test` MySQL 103/103, 1,421 assertions. See `docs/PROGRESS.md` for the current commit. `php vendor/bin/pint --test --format agent` passed. Use only isolated test data; never reset the owner's local game database.

## Continue implementation

Take the highest priority unfinished verified task in `docs/NEXT_TASKS.md`. Versioned tool/labor postings exist; next, a reviewed tool wear/repair or worker wage rule built on them, or a narrower prerequisite proven necessary by the code. Keep costs configurable, simulated, auditable and explicit in the ledger; do not silently change the 50 TG starter recipe or published market limits. Add relevant SQLite and isolated MySQL tests, including replay/concurrency where money or inventory changes. Update the local `/play` tester and API documentation when a player-visible rule changes. Record exact commands and results.

Keep real payments and withdrawals disabled. Do not enable live seed restock, public player market orders or production administrator powers without their required review and authorization. Use one agent at a time on the shared branch. After each tested slice, update `PROGRESS`, `NEXT_TASKS`, `DECISIONS` and `KNOWN_ISSUES`, commit the verified work, and push only with the owner's explicit authorization. Leave a clear owner test procedure and next action.
