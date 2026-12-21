# Architecture and migration path

## Verified slice

The economic sandbox is a Node ES module package with no third-party runtime dependencies. `src/economy.js` holds pure pricing, taxes, order matching and reserve functions. `src/ledger.js` holds the zero-sum TG journal. `src/finance.js` holds an entirely simulated cash treasury. `src/simulation.js` runs reproducible aggregate cohorts with a seeded random generator. `src/server.js` serves a loopback-only dashboard and simulation API; `src/cli.js` exports JSON/CSV. Configuration is validated in `src/config.js` and included in every run's metadata. The browser never settles TG.

Project-local TypeScript now checks the existing JavaScript modules using `allowJs`, `checkJs`, `noEmit` and shared contracts in `types/`. The gate is not yet strict; migrating the implementation to TypeScript remains work. `npm run typecheck` and `npm test` both pass. The Node sandbox remains a design tool, not the authoritative production server.

`server/` contains the preferred Laravel 13 foundation with Sanctum 4 API authentication. Local development uses SQLite; an isolated WAMP MySQL 8.4.7 test database also passes the server suite, including multi-process market, depot and production completion tests. MySQL remains the target for UAT/live. Registration atomically creates a capped 100,000 TG starter allocation and two idle workers. The authenticated wallet statement reports available/reserved balances with zero eligible TG. A finite NPC wheat depot supplies stock through a server-controlled TG transfer. A timed wheat production service charges test TG when an idle owned worker starts and credits stock once after the server-set ready time; a new PHP process can recover a due job. An internal `MarketService` reserves stock or starter TG, matches crossing wheat orders, settles inventory and zero-sum TG postings with virtual tax/fee in one database transaction, and releases reservations on cancellation. A backend test exercises production output through a market fill. No plot, equipment, input-material rule, business or playable client exists. The Laravel app does not invoke the Node sandbox and has no player order or real finance routes. Tokens are limited to `game:read` and `game:play`, expire after 30 days, and are intended for the early API/mobile boundary. A first-party browser client needs Sanctum's session/CSRF flow when it is built.

## Target boundaries, not implemented

The concept's preferred web client is Phaser 3 plus Vue 3/Vite/Pinia, with responsive UI and client-only animation. The authoritative API will grow in Laravel with MySQL transactions and Redis queues/scheduler, using the same simulation rules or a carefully verified port. Tauri and Capacitor are later wrappers. A single modular server is preferred until measured load requires separation. No playable map, production queue, WebSocket channel or platform wrapper is present yet.

Target flow: authenticated client intent → API validation/authorization → transaction and idempotency key → authoritative game rules/ledger → persisted state and audit → batched client state. Client positions and animations interpolate from server task timestamps; they never settle inventory or currency. Server clock and bounded catch-up are required for offline work.

## Config and change control

The current sandbox uses an immutable validated config per run, with a `rulesVersion` string and full effective values in output. Dashboard edits are ephemeral and affect only the requested run. A future database-backed config requires version, effective time, validation, diff, maker-checker approval, rollback and audit. The local sandbox must never silently become a live admin API.
