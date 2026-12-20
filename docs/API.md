# Local API and future contract

`GET /` returns the local sandbox dashboard. `POST /api/simulate` accepts JSON `{ "players": 100, "months": 1, "seed": 1, "scenario": "baseline", "config": {} }` and returns metadata, monthly rows and an audit summary. Valid sizes are 1–100,000 players and 1, 3, 6 or 12 months; the dashboard offers 100/1,000/10,000/100,000. Unknown keys, invalid config and any attempt to enable real payments/withdrawals are rejected. Bodies are limited to 16 KiB. The process binds to `127.0.0.1` only. There is no persistent state or authentication, so this endpoint must remain a local development tool.

`POST /api/compare` accepts the same body. It runs a default-rule baseline and the requested variant with identical population, seed and horizon, then returns each month's baseline, variant and delta metrics plus the full variant result. A delta is variant minus baseline. This endpoint also performs only in-memory simulation.

Each simulation month includes `soeDecisions` with industry, from/to SOE count, reason and forecast gap. The current reasons are `unmet-funded-demand`, `excess-capacity` and `insufficient-soe-budget`.

The future authoritative REST API requires accounts, session/CSRF or token auth, role authorization, idempotency keys, input validation, rate limits and server-side transaction boundaries. It will expose world chunks, business state, task intents, orders, balances and audited statements. No client-supplied balance, price settlement, worker completion or config version may override the server. API and WebSocket contracts should be typed and versioned when the production server is scaffolded.
