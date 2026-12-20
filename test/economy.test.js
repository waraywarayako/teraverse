import test from 'node:test';
import assert from 'node:assert/strict';
import { basisPoints, incomeTax, marketReference, matchOrders, requiredOperatingReserve } from '../src/economy.js';
import { Ledger } from '../src/ledger.js';
import { SandboxTreasury } from '../src/finance.js';
import { validateConfig } from '../src/config.js';
import { planSOEs, runSimulation } from '../src/simulation.js';

test('marginal tax and market reference follow the concept examples', () => {
  assert.equal(incomeTax(5_000_000), 218_000);
  assert.equal(incomeTax(100_000), 0);
  assert.equal(basisPoints(101, 100), 1);
  assert.deepEqual(marketReference({ base: 20, demand: 1_200, supply: 1_000, floor: 5, ceiling: 100 }), { raw: 23.14, priceTG: 23 });
  assert.deepEqual(marketReference({ base: 20, demand: 1_000, supply: 2_000, floor: 5, ceiling: 100 }), { raw: 11.49, priceTG: 11 });
  assert.equal(marketReference({ base: 20, demand: 10_000, supply: 1, floor: 5, ceiling: 100, previous: 20 }).priceTG, 24);
});

test('orders obey price, budget and self trade checks', () => {
  const match = matchOrders([{ id: 'buy', owner: 'npc', quantity: 10, priceTG: 20, budgetTG: 70 }],
    [{ id: 'sell', owner: 'p1', quantity: 10, priceTG: 20 }]);
  assert.deepEqual(match.fills, [{ buyId: 'buy', sellId: 'sell', buyer: 'npc', seller: 'p1', quantity: 3, priceTG: 20, totalTG: 60 }]);
  assert.equal(matchOrders([{ id: 'b', owner: 'same', quantity: 2, priceTG: 20 }],
    [{ id: 's', owner: 'same', quantity: 2, priceTG: 10 }]).fills.length, 0);
});

test('ledger is zero sum, idempotent and atomic on failure', () => {
  const ledger = new Ledger(100);
  assert.throws(() => ledger.post('mint', 'direct mint', [{ account: 'issuer', delta: -1 }, { account: 'player:starter', delta: 1 }]), /capped issue/);
  assert.equal(ledger.issue('issue', 'player:starter', 100), true);
  assert.equal(ledger.issue('issue', 'player:starter', 100), false);
  assert.throws(() => ledger.issue('more', 'player:starter', 1), /issuance cap/);
  ledger.transfer('sale', 'player:starter', 'system', 30, 'virtual cost');
  assert.throws(() => ledger.transfer('too-much', 'player:starter', 'system', 71, 'cost'), /insufficient/);
  assert.throws(() => ledger.post('bad', 'unbalanced', [{ account: 'system', delta: -1 }, { account: 'player:starter', delta: 2 }]), /unbalanced/);
  assert.equal(ledger.balance('player:starter'), 70);
  assert.equal(ledger.circulation(), 100);
  assert.equal(ledger.entries().length, 2);
  assert.throws(() => ledger.transfer('sale', 'player:starter', 'system', 31, 'virtual cost'), /conflicting idempotency/);
  assert.equal(ledger.reverse('undo-sale', 'sale'), true);
  assert.equal(ledger.reverse('undo-sale', 'sale'), false);
  assert.throws(() => ledger.reverse('other-undo', 'sale'), /already reversed/);
  assert.equal(ledger.balance('player:starter'), 100);
  assert.equal(ledger.reconcile(), true);
});

test('reserve limits candidates and treasury cannot overcommit', () => {
  assert.deepEqual(requiredOperatingReserve({ salaries: 300_000, rent: 200_000, tax: 150_000,
    production: 500_000, maintenance: 100_000, buffer: 250_000 }, 5_000_000, 4_000_000),
  { parts: { salaries: 300_000, rent: 200_000, tax: 150_000, production: 500_000, maintenance: 100_000, buffer: 250_000 },
    requiredTG: 1_500_000, freeTG: 3_500_000, candidateTG: 3_500_000 });
  const cash = new SandboxTreasury();
  // PHP 140,000 collected, PHP 40,000 expenses/reserves, 30% of surplus allocated.
  cash.settleMonth('m1', 14_000_000, 4_000_000, 3_000);
  assert.equal(cash.uncommittedCentavos, 3_000_000);
  assert.equal(cash.retainedCentavos, 7_000_000);
  assert.equal(cash.quoteRate(1_000_000_000, 0.3, 20_000), 2307);
  cash.commit('reward:1', 500_000);
  assert.equal(cash.commit('reward:1', 500_000), false);
  assert.throws(() => cash.commit('reward:1', 499_999), /conflicting idempotency/);
  assert.throws(() => cash.commit('reward:2', 3_000_000), /unfunded/);
  assert.equal(cash.committedCentavos, 500_000);
  assert.equal(cash.reconcile(), true);
});

test('unpaid cash expenses are visible and settle before new allocation', () => {
  const cash = new SandboxTreasury();
  cash.settleMonth('m1', 0, 500, 3_000);
  assert.equal(cash.unpaidExpensesCentavos, 500);
  cash.settleMonth('m2', 1_000, 0, 3_000);
  assert.equal(cash.unpaidExpensesCentavos, 0);
  assert.equal(cash.uncommittedCentavos, 150);
  assert.equal(cash.reconcile(), true);
});

test('SOE balancing obeys capacity, change and finite budget', () => {
  const config = validateConfig();
  const metrics = Array.from({ length: 8 }, (_, i) => ({ demand: i === 0 ? 5_000 : 1_000, safetyStock: 0, inventory: 0, playerOutput: 0 }));
  const plan = planSOEs(metrics, Array(8).fill(0), config, 2_000);
  assert.equal(plan.next.reduce((a, b) => a + b, 0), 2);
  assert.ok(plan.next.every(n => n <= 10));
  assert.deepEqual(planSOEs(metrics, Array(8).fill(2), config, 0).next, Array(8).fill(0));
});

test('simulation is reproducible and enforces sandbox finance flags', () => {
  const options = { players: 100_000, months: 12, seed: 42, scenario: 'logistics-shortage' };
  const first = runSimulation(options);
  assert.deepEqual(first, runSimulation(options));
  assert.equal(first.rows.length, 12);
  assert.equal(first.audit.reconciled, true);
  assert.ok(first.rows.every(row => row.totalActiveSOEs <= 80 && row.npcRemainingTG >= 0 && row.soeRemainingTG >= 0));
  assert.ok(first.rows.every(row => row.industries.every(i => i.endingInventory <= i.demand && i.balanceTG >= 0)));
  assert.equal(first.rows.at(-1).eligibleCirculationTG, 0);
  assert.equal(first.rows.at(-1).rewardRateCentavosPerMillionTG, null);
  assert.throws(() => runSimulation({ config: { realWithdrawalsEnabled: true } }), /disabled/);
});
