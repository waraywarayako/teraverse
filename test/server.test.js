import test from 'node:test';
import assert from 'node:assert/strict';
import { createSandboxServer } from '../src/server.js';

test('local sandbox API returns simulated state and rejects unknown input', async () => {
  const server = createSandboxServer();
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  try {
    const base = `http://127.0.0.1:${server.address().port}`;
    const page = await fetch(base);
    assert.equal(page.status, 200);
    assert.match(await page.text(), /Economic Sandbox/);
    const response = await fetch(`${base}/api/simulate`, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ players: 100, months: 1, seed: 1 }) });
    assert.equal(response.status, 200);
    const result = await response.json();
    assert.equal(result.rows[0].industries.length, 8);
    assert.equal(result.metadata.realPaymentsEnabled, false);
    const configured = await fetch(`${base}/api/simulate`, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ players: 100, months: 1, seed: 1, config: { soeGlobalCap: 0, saleTaxBasisPoints: 0 } }) });
    assert.equal(configured.status, 200);
    const configuredResult = await configured.json();
    assert.equal(configuredResult.rows[0].totalActiveSOEs, 0);
    assert.equal(configuredResult.rows[0].industries.reduce((sum, row) => sum + row.saleTaxTG, 0), 0);
    const compared = await fetch(`${base}/api/compare`, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ players: 100, months: 3, seed: 1, config: { soeGlobalCap: 0 } }) });
    assert.equal(compared.status, 200);
    const comparison = await compared.json();
    assert.equal(comparison.months.length, 3);
    assert.ok(comparison.months.some(row => row.delta.totalActiveSOEs < 0));
    assert.equal(comparison.variant.metadata.realWithdrawalsEnabled, false);
    const bad = await fetch(`${base}/api/simulate`, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ config: { realPaymentsEnabled: true } }) });
    assert.equal(bad.status, 400);
  } finally {
    await new Promise(resolve => server.close(resolve));
  }
});
