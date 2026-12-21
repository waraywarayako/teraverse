# Local API and future contract

## Laravel account foundation (`127.0.0.1:8000` locally)

`POST /api/auth/register` accepts `name`, normalized `email`, `password` and `password_confirmation`; it atomically creates an account, 100,000 starter TG in the capped ledger and a 30-day `game:read` bearer token. The global starter issuance cap is 10 billion TG; exhaustion returns 503 and rolls back registration. `POST /api/auth/login` accepts email/password and returns a new token. `GET /api/auth/me` returns id/name/email and a wallet summary when sent `Authorization: Bearer <token>`. `POST /api/auth/logout` revokes the presented token. Registration and login are throttled to five requests per minute per client. Validation errors are JSON. No land, business or admin privilege is created at registration. These are local development endpoints; role-based admin and browser session/CSRF flows remain tasks.

`GET /api/wallet/statement` requires a bearer token with `game:read`. It returns `totalTG`, available `starterTG`, `reservedTG`, `eligibleTG` (always zero) and that player's ledger `entries` with transaction ID, reason, rules version, origin, account key, signed TG delta and posting time. A caller cannot select another user by query parameter. The market service is internal and has no HTTP routes yet. There are no public transfer, order, top-up, conversion or withdrawal routes.

## Node economic sandbox (`127.0.0.1:4173` locally)

`GET /` returns the local sandbox dashboard. `POST /api/simulate` accepts JSON `{ "players": 100, "months": 1, "seed": 1, "scenario": "baseline", "config": {} }` and returns metadata, monthly rows and an audit summary. Valid sizes are 1–100,000 players and 1, 3, 6 or 12 months; the dashboard offers 100/1,000/10,000/100,000. Unknown keys, invalid config and any attempt to enable real payments/withdrawals are rejected. Bodies are limited to 16 KiB. The process binds to `127.0.0.1` only. There is no persistent state or authentication, so this endpoint must remain a local development tool.

`POST /api/compare` accepts the same body. It runs a default-rule baseline and the requested variant with identical population, seed and horizon, then returns each month's baseline, variant and delta metrics plus the full variant result. A delta is variant minus baseline. This endpoint also performs only in-memory simulation.

Each simulation month includes `soeDecisions` with industry, from/to SOE count, reason and forecast gap. The current reasons are `unmet-funded-demand`, `excess-capacity` and `insufficient-soe-budget`.

The future authoritative REST API requires accounts, session/CSRF or token auth, role authorization, idempotency keys, input validation, rate limits and server-side transaction boundaries. It will expose world chunks, business state, task intents, orders, balances and audited statements. No client-supplied balance, price settlement, worker completion or config version may override the server. API and WebSocket contracts should be typed and versioned when the production server is scaffolded.
