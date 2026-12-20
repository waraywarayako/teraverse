# Changelog

## Unreleased — SOE balancing controls

- Added configurable DEBS activation/deactivation buffers and cooldown.
- Logged every SOE count change and funding-forced shutdown in monthly simulation output and the dashboard.
- Added tests for threshold, cooldown and finite-budget override behavior.

## Unreleased — scenario comparison slice

- Added same-seed baseline comparisons in the dashboard, API and CLI, with monthly deltas and CSV export.
- Added declining activity and cash revenue stress presets plus a simulated quote demo config.
- Added tests for comparison determinism, stress outcomes and CLI/API exports.

## Unreleased — foundation and first economic sandbox slice

- Initialized a project-local Git repository.
- Added a dependency-free Node aggregate simulation, finite TG ledger and simulated cash treasury.
- Added a loopback dashboard, JSON API, CLI JSON/CSV export, environment check and automated tests.
- Documented implemented rules, architecture, schema proposal, security boundary and remaining work.
