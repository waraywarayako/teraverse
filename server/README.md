# TerraVerse API foundation

This Laravel 13 app is the planned authoritative server boundary. Its current endpoints authenticate accounts, issue capped starter Terra Gold and return a wallet statement. An internal market service can reserve and settle wheat orders with persisted inventory and TG postings; no player order endpoint or production source exists yet. The Node economic sandbox at the repository root remains a separate local design tool. Registration does not create a plot, workers, or a business yet.

## Local setup

From the repository root, run `npm run setup:server` after `composer install --no-interaction` in this directory. The setup command creates an ignored local `.env` and SQLite file, generates an app key if absent, and runs migrations. It refuses non-local and non-SQLite settings. For tests, run `php artisan test --compact`; tests use in-memory SQLite and a fixed test-only key. Start locally with `php artisan serve --host=127.0.0.1 --port=8000`.

## API boundary

- `POST /api/auth/register`: name, email, password, password_confirmation. Atomically creates a user, 100,000 starter TG and a 30-day `game:read` bearer token, subject to the global issuance cap.
- `POST /api/auth/login`: email and password. Returns a new 30-day `game:read` token.
- `GET /api/auth/me`: requires `Authorization: Bearer <token>` and returns public user fields.
- `POST /api/auth/logout`: revokes the presented bearer token.
- `GET /api/wallet/statement`: requires a `game:read` bearer token and returns only that player's available/reserved starter balances and ledger entries. Eligible TG is zero.

Registration and login are limited to five requests per minute per client. Passwords are hashed, emails are normalized, and the API never accepts a client-supplied wallet balance. The web welcome page is still scaffold content; no playable client is connected. API tokens are for the early API/mobile boundary. A first-party browser client will use Sanctum session/CSRF authentication when it is built. There are no admin accounts, payment or withdrawal endpoints.

See the root [concept](../docs/TERRAVERSE_GAME_CONCEPT.md), [architecture](../docs/ARCHITECTURE.md), and [progress](../docs/PROGRESS.md).
