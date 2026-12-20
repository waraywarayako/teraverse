# TerraVerse: Living Economy

TerraVerse is at the first verified sandbox slice. The project currently runs a local, aggregate economic simulation and dashboard. It is **not yet a playable game**. The implementation source of truth is [docs/TERRAVERSE_GAME_CONCEPT.md](docs/TERRAVERSE_GAME_CONCEPT.md).

## Run locally

Requires Node 22 or newer. No package download is needed for this slice.

```powershell
npm run check:env
npm test
npm run sandbox
```

Open `http://127.0.0.1:4173`. The server binds only to loopback. To change the port, set `TERRAVERSE_SANDBOX_PORT` in the process environment. It does not read `.env` automatically.

The CLI can produce reproducible JSON or CSV:

```powershell
npm run simulate -- --players 1000 --months 3 --seed 7 --scenario no-revenue --format csv
node src/cli.js --players 100 --months 3 --seed 4 --scenario revenue-decline --config config/sandbox-quote-demo.json --compare baseline --format csv
```

Use `node src/cli.js` when redirecting CSV to a file so npm's command banner is omitted. `--config` loads a project-local JSON rule override; `--compare baseline` runs the default baseline with the same seed and produces monthly deltas. The dashboard compares each run with that baseline and exports both detailed and comparison CSV.

SOE balancing has configurable activation/deactivation buffers and a cooldown. Each monthly result includes the SOE decisions and reasons; a depleted SOE budget forces a recorded shutdown even during cooldown.

Supported sizes: 1 to 100,000 players; 1, 3, 6 or 12 game months. The dashboard offers the requested standard sizes. Scenarios: `baseline`, `no-revenue`, `demand-spike`, `agriculture-oversupply`, `logistics-shortage`, `inactivity`, `revenue-decline`.

## Current boundary

The simulation uses test TG and simulated PHP centavos. No payment provider, payout endpoint, real account, persisted player state, or public server is present. The dashboard is a local development tool, not an authenticated production admin panel. See [architecture](docs/ARCHITECTURE.md), [rules](docs/GAME_RULES.md), and [progress](docs/PROGRESS.md).
