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
```

Supported sizes: 100 to 100,000 players, with a hard maximum of 100,000; 1, 3, 6 or 12 game months. The dashboard offers the requested standard sizes. Scenarios: `baseline`, `no-revenue`, `demand-spike`, `agriculture-oversupply`, `logistics-shortage`.

## Current boundary

The simulation uses test TG and simulated PHP centavos. No payment provider, payout endpoint, real account, persisted player state, or public server is present. The dashboard is a local development tool, not an authenticated production admin panel. See [architecture](docs/ARCHITECTURE.md), [rules](docs/GAME_RULES.md), and [progress](docs/PROGRESS.md).
