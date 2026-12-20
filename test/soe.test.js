import test from 'node:test';
import assert from 'node:assert/strict';
import { validateConfig } from '../src/config.js';
import { planSOEs, runSimulation } from '../src/simulation.js';

const config = validateConfig();
const metrics = gap => Array.from({ length: 8 }, (_, i) => ({ demand: i === 0 ? gap : 0,
  safetyStock: 0, inventory: 0, playerOutput: 0 }));

test('SOE activation uses a buffer and cooldown prevents a quick reversal', () => {
  const empty = Array(8).fill(0);
  const quiet = planSOEs(metrics(24), empty, config, 100_000, { month: 1 });
  assert.equal(quiet.next[0], 0);
  const active = planSOEs(metrics(30), empty, config, 100_000, { month: 1 });
  assert.equal(active.next[0], 1);
  assert.deepEqual(active.decisions[0], { industry: 'agriculture', from: 0, to: 1,
    reason: 'unmet-funded-demand', forecastGapUnits: 30 });
  const held = planSOEs(metrics(0), active.next, config, 100_000, { month: 2, lastChanged: active.lastChanged });
  assert.equal(held.next[0], 1);
  assert.equal(held.desired[0], 0);
  const stopped = planSOEs(metrics(0), held.next, config, 100_000, { month: 3, lastChanged: held.lastChanged });
  assert.equal(stopped.next[0], 0);
  assert.equal(stopped.decisions[0].reason, 'excess-capacity');
});

test('SOE funding limit overrides cooldown and is logged', () => {
  const active = planSOEs(metrics(30), Array(8).fill(0), config, 100_000, { month: 1 });
  const forced = planSOEs(metrics(30), active.next, config, 0, { month: 2, lastChanged: active.lastChanged });
  assert.equal(forced.next[0], 0);
  assert.equal(forced.decisions[0].reason, 'insufficient-soe-budget');
  const run = runSimulation({ players: 100, months: 3, seed: 1 });
  assert.ok(run.rows.every(row => row.soeDecisions.every(decision => decision.from !== decision.to)));
  assert.ok(run.rows.every(row => row.totalActiveSOEs <= 80 && row.soeRemainingTG >= 0));
});
