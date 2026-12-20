# DECISIONS

- 2026-12-20: Canonical rules remain `TERRAVERSE_GAME_CONCEPT.md`. The Word companion and map are illustrative; no conflict was found. No design change to either source was made.
- 2026-12-20: Use a dependency-free Node ES module for the first runnable aggregate sandbox because TypeScript/Vue/Phaser/Laravel packages are absent from the starter and no package installation was verified. This is a provisional implementation choice, not a framework switch; the intended client/server boundaries remain in `ARCHITECTURE.md`.
- 2026-12-20: Keep the current dashboard on loopback only. It has no accounts or role system and is strictly a local development tool.
- 2026-12-20: Track integer TG and cash centavos separately. Initial TG issuance is finite; NPC trades transfer from their finite budget. Default reward eligibility is zero. The sandbox-only eligibility toggle cannot enable real payments or withdrawals.
- 2026-12-20: In this aggregate model, one simulation step is one game month, income tax uses estimated per-player profit, SOE output is capacity rather than a settled market order, and ROR includes only next operating cost plus emergency buffer. These approximations are visible in output/docs and must not be mistaken for final authoritative game rules.
- 2026-12-20: Store a full effective config with every result. Dashboard changes are per-run only. Future live config requires persisted versions, approval and rollback.
- 2026-12-20: Compare a scenario or rule override against default rules using the same player count, month count and random seed. Report variant-minus-baseline deltas and retain both audit summaries. This is a local design experiment, not an automatic live rule change.
- 2026-12-20: Model inactivity as a transparent monthly activity decline and revenue decline as a transparent collected-cash reduction while expenses remain due. These stress presets are explicitly labeled estimates.
