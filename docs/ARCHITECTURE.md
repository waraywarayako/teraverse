# Architecture and migration path

## Verified slice

The code is a project-local Node ES module package with no third-party runtime dependencies. `src/economy.js` holds pure pricing, taxes, order matching and reserve functions. `src/ledger.js` holds the zero-sum TG journal. `src/finance.js` holds an entirely simulated cash treasury. `src/simulation.js` runs reproducible aggregate cohorts with a seeded random generator. `src/server.js` serves a loopback-only dashboard and simulation API; `src/cli.js` exports JSON/CSV. Configuration is validated in `src/config.js` and included in every run's metadata. The browser never settles TG.

This starts the preferred modular TypeScript/Node simulation boundary without installing dependencies. Native JavaScript was chosen for the first runnable slice because TypeScript, Vue, Phaser, Redis and Laravel packages are not present in the starter; it avoids an unverified dependency install. Before production use, migrate these modules to TypeScript and add typechecking. No existing framework was replaced.

## Target boundaries, not implemented

The concept's preferred web client is Phaser 3 plus Vue 3/Vite/Pinia, with responsive UI and client-only animation. The authoritative API is planned in Laravel with MySQL transactions and Redis queues/scheduler, using the same simulation rules or a carefully verified port. Tauri and Capacitor are later wrappers. A single modular server is preferred until measured load requires separation. No framework package, app wrapper, database, authentication service, queue, WebSocket channel or playable map is present yet.

Target flow: authenticated client intent → API validation/authorization → transaction and idempotency key → authoritative game rules/ledger → persisted state and audit → batched client state. Client positions and animations interpolate from server task timestamps; they never settle inventory or currency. Server clock and bounded catch-up are required for offline work.

## Config and change control

The current sandbox uses an immutable validated config per run, with a `rulesVersion` string and full effective values in output. Dashboard edits are ephemeral and affect only the requested run. A future database-backed config requires version, effective time, validation, diff, maker-checker approval, rollback and audit. The local sandbox must never silently become a live admin API.
