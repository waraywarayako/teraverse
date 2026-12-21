import test from 'node:test';
import assert from 'node:assert/strict';
import { calibrateWheatBand } from '../src/market-calibration.js';

const matrix = { players: [100, 1_000], seeds: [1], months: 3,
  scenarios: ['baseline', 'demand-spike', 'agriculture-oversupply'] };
const rules = { rulesVersion: 'market-3', minUnitPriceTG: 1, maxUnitPriceTG: 200 };

test('calibration replays reproducible agriculture proxy scenarios against a market band', () => {
  const report = calibrateWheatBand(rules, matrix);
  assert.deepEqual(report, calibrateWheatBand(rules, matrix));
  assert.equal(report.benchmark, 'agriculture-sector-price-proxy');
  assert.equal(report.marketRulesVersion, 'market-3');
  assert.equal(report.results.length, 3);
  for (const result of report.results) {
    assert.equal(result.observations, 6);
    assert.equal(result.reference.outsideBand, 0);
    assert.ok(result.reference.minPriceTG >= 1);
    assert.ok(result.reference.maxPriceTG <= 200);
    assert.ok(result.settledObservations <= result.observations);
  }

  const narrow = calibrateWheatBand({ ...rules, minUnitPriceTG: 5, maxUnitPriceTG: 5 }, matrix);
  assert.ok(narrow.results.some(result => result.reference.outsideBand > 0));
  assert.ok(narrow.results.every(result => result.withSales.outsideBand <= result.reference.outsideBand));
});

test('calibration rejects invalid market rules and scenario matrices', () => {
  assert.throws(() => calibrateWheatBand({ ...rules, minUnitPriceTG: 201 }), /market maximum/);
  assert.throws(() => calibrateWheatBand(rules, { ...matrix, scenarios: ['unknown'] }), /Unknown scenario/);
  assert.throws(() => calibrateWheatBand(rules, { ...matrix, months: 2 }), /Invalid calibration matrix/);
});
