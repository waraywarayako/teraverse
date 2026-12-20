import test from 'node:test';
import assert from 'node:assert/strict';
import { compareSimulation } from '../src/comparison.js';
import { runSimulation } from '../src/simulation.js';

test('same seed and default rules produce zero comparison deltas', () => {
  const report = compareSimulation({ players: 1_000, months: 3, seed: 17 });
  assert.deepEqual(report, compareSimulation({ players: 1_000, months: 3, seed: 17 }));
  assert.equal(report.months.length, 3);
  for (const month of report.months) {
    for (const [key, value] of Object.entries(month.delta)) if (key !== 'month') assert.equal(value, 0, key);
  }
  assert.equal(report.baselineAudit.reconciled, true);
  assert.equal(report.variantAudit.reconciled, true);
});

test('config and stress scenarios change measured outcomes', () => {
  const capped = compareSimulation({ players: 100, months: 3, seed: 1, config: { soeGlobalCap: 0 } });
  assert.ok(capped.months.some(month => month.delta.totalActiveSOEs < 0));
  assert.ok(capped.months.every(month => month.variant.totalActiveSOEs === 0));

  const normal = runSimulation({ players: 1_000, months: 6, seed: 4 });
  const inactive = runSimulation({ players: 1_000, months: 6, seed: 4, scenario: 'inactivity' });
  assert.ok(inactive.rows[5].industries[0].playerOutput < normal.rows[5].industries[0].playerOutput);

  const cashConfig = { cashCollectedCentavosPerMonth: 1_000, cashExpensesCentavosPerMonth: 500 };
  const decline = runSimulation({ players: 100, months: 6, seed: 2, scenario: 'revenue-decline', config: cashConfig });
  assert.equal(decline.rows[0].cash.collectedCentavos, 1_000);
  assert.equal(decline.rows[5].cash.collectedCentavos, 2_500);
  assert.ok(decline.rows[5].cash.unpaidExpensesCentavos > 0);
  const noRevenue = compareSimulation({ players: 100, months: 3, seed: 2, scenario: 'no-revenue', config: cashConfig });
  assert.equal(noRevenue.variant.rows[2].cash.collectedCentavos, 0);
  assert.equal(noRevenue.variant.rows[2].cash.uncommittedCentavos, 0);
});
