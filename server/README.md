# TerraVerse API foundation

This Laravel 13 app is the planned authoritative server boundary. Its current endpoints authenticate accounts, issue capped starter Terra Gold, return a wallet statement, let players buy wheat from a finite NPC depot and run timed wheat jobs with two starter workers. An internal market service reserves and settles wheat orders with persisted inventory and TG postings; no player order endpoint exists yet. The Node economic sandbox at the repository root remains a separate local design tool. Registration does not create a plot or business yet.

## Local setup

From the repository root, run `npm run setup:server` after `composer install --no-interaction` in this directory. The setup command creates an ignored local `.env` and SQLite file, generates an app key if absent, and runs migrations. It refuses non-local and non-SQLite settings. For tests, run `php artisan test --compact`; tests use in-memory SQLite and a fixed test-only key. Start locally with `php artisan serve --host=127.0.0.1 --port=8000`.

## API boundary

- `POST /api/auth/register`: name, email, password, password_confirmation. Atomically creates a user, 100,000 starter TG and a 30-day `game:read`/`game:play` bearer token, subject to the global issuance cap.
- `POST /api/auth/login`: email and password. Returns a new 30-day `game:read`/`game:play` token.
- `GET /api/auth/me`: requires `Authorization: Bearer <token>` and returns public user fields.
- `POST /api/auth/logout`: revokes the presented bearer token.
- `GET /api/wallet/statement`: requires a `game:read` bearer token and returns only that player's available/reserved starter balances and ledger entries. Eligible TG is zero.
- `GET /api/market/wheat/rules`: requires `game:read`; publishes current `market-3` wheat order bounds (1–200 TG/unit, up to 1,000 units), hourly limit, virtual tax/fee and inventory cap. There is no player order mutation route.
- `GET /api/market/wheat/history?days=7`: requires `game:read`; returns up to 30 UTC days of settled-fill daily counts, volume, low/high and integer volume-weighted wheat prices. No player IDs or NPC depot purchases appear.
- `GET /api/supply/wheat`: requires `game:read`; returns remaining NPC wheat stock and its current fixed 10 TG unit price.
- `POST /api/supply/wheat/purchase`: requires `game:play`; accepts `quantity` (1–1,000) and `requestKey` (8–80 letters, digits, `_` or `-`). Moves finite wheat to the player and starter TG to a system account once per key. A replay returns the original receipt.
- `GET /api/production/state`: requires `game:read`; returns the fixed wheat recipe, the player's two workers, recent jobs and wheat inventory.
- `POST /api/production/jobs`: requires an actual `game:play` bearer token; accepts `workerId` and `requestKey`. Starts one `grow-wheat` job on an idle owned worker, charges 50 test TG and sets a server-controlled 10-minute ready time.
- `POST /api/production/jobs/{job}/complete`: requires `game:play`; after the ready time, credits 100 wheat exactly once and frees the worker. An early attempt returns 409.

Registration and login are limited to five requests per minute per client. Passwords are hashed, emails are normalized, and the API never accepts a client-supplied wallet balance, job output, cost or ready time. The configurable wheat inventory ceiling defaults to 1,000,000 held-plus-buy-reserved units per player. Buy orders reserve space, fills convert that reservation into stock, and cancellation releases it. NPC purchases and production completion also check the ceiling; over-capacity mutations roll back. The internal market limits each player to 100 new orders in a rolling hour and skips pairs recorded in `market_trade_blocks`. Automatic link detection and block management are pending. The web welcome page is still scaffold content; no playable client is connected. This production slice has no land, input-material or equipment rules yet. A first-party browser client needs a designed session/CSRF flow. There are no admin accounts, payment or withdrawal endpoints.

For local automatic due-job settlement, run `php artisan schedule:work` in a separate terminal while the API is running, or invoke `php artisan production:complete-due` manually. The registered minute schedule checks up to 100 due jobs per run. Full-inventory jobs remain pending and are retried after five minutes. No background scheduler process or Redis queue is installed by setup, so offline progress requires this local process to stay running.

See the root [concept](../docs/TERRAVERSE_GAME_CONCEPT.md), [architecture](../docs/ARCHITECTURE.md), and [progress](../docs/PROGRESS.md).

For local calibration, `php artisan market:export-wheat-rules` exports the current published limits as JSON; from the repository root, `npm run calibrate:market` compares them with the aggregate agriculture proxy. For a manual trading-pair review report, run `php artisan market:monitor-wheat --days=7`. It reports repeated and two-way fill pairs to the operator only; it does not block accounts or change TG.

`php artisan market:scan-wheat --days=7` records review cases and evidence events for flagged pairs. `php artisan market:review-cases --limit=20` lists open cases in the local operator console. The scan is registered hourly with Laravel's scheduler but runs only while a schedule runner is operating. Cases do not block trades or change balances. Local-only `php artisan market:reviewer-role EMAIL grant --reason="Local review access"` can assign a narrow reviewer role to an existing account; `revoke` removes it. A subsequent login issues a token with `market:review`. `GET /api/admin/market/review-cases` lists open cases; `GET /api/admin/market/review-cases/{case}/evidence` reads bounded fill-level snapshot evidence; `POST /api/admin/market/review-cases/{case}/dismiss` records an idempotent reasoned dismissal. The reviewer API also records evidence-bound block proposals and approve/reject decisions by a second account through `/api/admin/market/block-proposals`; all reviewer routes require a current role and real scoped bearer token. Approval remains a recommendation and creates no trade block; appeal and enforcement endpoints are pending.
