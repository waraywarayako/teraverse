# Testing and verification

Run `npm test` for Node's built-in unit/integration tests. `npm run check:env` reports local tools. `npm run simulate -- --players 100000 --months 12 --seed 42 --scenario logistics-shortage --format json` exercises the upper aggregate size. `node --check` can parse individual JS files if needed. The tests cover tax and price examples, budgeted order matching, ledger atomicity and idempotency, operating reserve, treasury funding/reconciliation, SOE caps, cooldown, buffers and funding override, deterministic simulation, baseline comparisons/stress changes, CLI CSV, and the local HTTP API.

There is no TypeScript typecheck or compiled build yet because no TypeScript compiler or client toolchain is installed. There is no database, concurrency or browser performance test yet. Do not claim mobile FPS or payload targets without measurement. Record exact session results in `PROGRESS.md`.
