# TerraVerse: Living Economy

TerraVerse currently runs a local aggregate economic simulation/dashboard and a separate Laravel account API foundation. It is **not yet a playable game**. The implementation source of truth is [docs/TERRAVERSE_GAME_CONCEPT.md](docs/TERRAVERSE_GAME_CONCEPT.md).

## Run locally

Requires Node 22 or newer for the sandbox. The Laravel API foundation additionally requires PHP 8.3+ and Composer.

```powershell
npm run check:env
npm test
npm run sandbox
```

Open `http://127.0.0.1:4173`. The server binds only to loopback. To change the port, set `TERRAVERSE_SANDBOX_PORT` in the process environment. It does not read `.env` automatically.

## Laravel API foundation

The `server/` app is separate from the aggregate sandbox. It provides account registration/login, bearer-token profile access, logout, capped starter TG issuance, an authenticated wallet statement, a finite NPC wheat depot and timed wheat jobs with two starter workers and one basic hand hoe per worker. Registration credits 100,000 test TG through a zero-sum ledger. A player can buy wheat from the depot or spend test TG and worker time to produce wheat. A registered Laravel schedule can complete due jobs while its runner operates. A tested internal market service matches wheat orders using reserved stock/TG and storage; authenticated read routes publish its provisional wheat limits and settled daily price history. An operator scan can persist suspicious trading-pair review cases and evidence. A narrow bearer-token reviewer API can list cases, inspect captured fill evidence, dismiss cases and record two-reviewer block recommendations; affected players can read generic notices, submit appeals and see independent verdicts. These records do not block accounts. Player-to-player order routes and the full 2D world are still pending; a local starter farm view now exists. For a fresh clone:

```powershell
npm ci
npm run typecheck
cd server
composer install --no-interaction
cd ..
npm run setup:server
cd server
php artisan test --compact
php artisan serve --host=127.0.0.1 --port=8000
```

`setup:server` creates a local ignored `.env` and SQLite database if absent, generates an app key if needed, then runs migrations. It refuses non-local or non-SQLite settings. API routes are under `/api/auth`, `/api/wallet/statement`, `/api/market/wheat`, `/api/supply/wheat` and `/api/production`; see [API](docs/API.md). The Laravel server is still a foundation slice, not a production deployment.

For a browser test of the current economy flow, open `http://127.0.0.1:8000/play` after starting Laravel. Register with a unique email and a password of at least 12 characters, confirm 100,000 starter TG and a starter farmland coordinate, then buy one wheat seed for 5 simulated TG. Start a wheat job with an idle worker, active farmland and usable hand hoe: it consumes the owned seed and charges 45 TG for operations, so seed purchase plus start costs 50 TG. With no owned seed, a job instead takes one seed from the finite depot and charges 50 TG at start. Both paths produce 100 wheat after 10 server minutes. Refresh and click **Collect wheat** after it is ready, or run `php artisan schedule:work` in another terminal for automatic due-job settlement. Check the recent wallet activity for the TG charges, then sign out and back in to confirm the state persists. This local-only page uses server sessions and CSRF-protected forms; it creates no browser bearer token. The existing API still requires bearer tokens for its game mutation routes.

You can also buy wheat seeds from the finite depot on `/play` and hold up to 1,000. A job uses an owned seed first and charges 45 test TG at start because its 5 TG seed was paid at purchase. With no owned seed, it uses the direct depot path and charges 50 TG. Seed purchases and jobs record separate, auditable movements.

New wheat jobs require the player's active farmland lease and record that plot's ID. The initial rent-free date becomes the first paid-through date. After it, the player has two days of grace before new wheat jobs pause. The `/play` page offers an explicit 100 test TG renewal for seven days, with a visible ledger charge; no rent is charged automatically. A job already started can finish if the lease later becomes overdue or suspended.

To inspect the scheduler backlog without changing jobs, run `cd server; php artisan production:status`. After starting a job, `future` should increase; after its ready time without a scheduler, `ready` should increase. Completion moves it out of `pending` and into `completedLast24Hours`. The report now includes the last due-check run and last success, including manual invocations; it does not prove a persistent scheduler is active.

For a read-only check of finite wheat seed stock, run `cd server; php artisan production:seed-status`. It reports depot stock, the separate reserve, recorded seed purchases, depot/owned production consumption and a reconciliation flag. The bounded manual restock command is restricted to local/testing; see the [server guide](server/README.md) before using it.

Completed wheat jobs also appear under **New production completions** on `/play` until you click **Mark these completions seen**. The acknowledgment survives sign-out and does not change inventory or TG. Existing completed jobs appear the first time this feature is used.

The local `/play` page now includes a top-down 2D starter farm view. The highlighted plot and worker status come from the server; the browser animates walking and work from the saved job time. Starting a wheat job lets you watch the worker move into the field, then the status changes to ready after server time. Background completion or a quick reload after **Collect wheat** briefly shows the worker carrying wheat back. The surrounding ground is decorative; this is an early world view, not the full playable map.

On a narrow screen the view starts zoomed into the farm so the workers remain visible. Use **Show nearby land** and **Zoom into farm** to switch between the overview and closer view. In the overview, use the pan buttons or focus the canvas and press arrow keys to move within the starter area. Select a tile to read its saved lease status or see that empty ground is decorative. These view controls do not change saved game state.

Run `npm run calibrate:market` to compare the current Laravel wheat bounds against the seeded agriculture-sector price proxy. The report is a benchmark, not an approved wheat pricing rule. The CLI can produce reproducible JSON or CSV:

```powershell
npm run simulate -- --players 1000 --months 3 --seed 7 --scenario no-revenue --format csv
node src/cli.js --players 100 --months 3 --seed 4 --scenario revenue-decline --config config/sandbox-quote-demo.json --compare baseline --format csv
```

Use `node src/cli.js` when redirecting CSV to a file so npm's command banner is omitted. `--config` loads a project-local JSON rule override; `--compare baseline` runs the default baseline with the same seed and produces monthly deltas. The dashboard compares each run with that baseline and exports both detailed and comparison CSV.

SOE balancing has configurable activation/deactivation buffers and a cooldown. Each monthly result includes the SOE decisions and reasons; a depleted SOE budget forces a recorded shutdown even during cooldown.

Supported sizes: 1 to 100,000 players; 1, 3, 6 or 12 game months. The dashboard offers the requested standard sizes. Scenarios: `baseline`, `no-revenue`, `demand-spike`, `agriculture-oversupply`, `logistics-shortage`, `inactivity`, `revenue-decline`.

## Current boundary

The simulation uses test TG and simulated PHP centavos. The Laravel API persists local accounts and starter TG, but has no payment provider, payout endpoint, business state or public server. The dashboard is a local development tool, not an authenticated production admin panel. See [architecture](docs/ARCHITECTURE.md), [rules](docs/GAME_RULES.md), and [progress](docs/PROGRESS.md).
