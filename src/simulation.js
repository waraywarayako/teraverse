import { INDUSTRIES, integer, validateConfig } from './config.js';
import { basisPoints, incomeTax, marketReference, matchOrders, requiredOperatingReserve } from './economy.js';
import { Ledger } from './ledger.js';
import { SandboxTreasury } from './finance.js';

const WEIGHTS = [25, 6, 8, 2, 4, 3, 1, 1];
const SCENARIOS = Object.freeze([
  'baseline', 'no-revenue', 'demand-spike', 'agriculture-oversupply',
  'logistics-shortage', 'inactivity', 'revenue-decline'
]);
export { SCENARIOS };

function rng(seed) {
  let state = seed >>> 0;
  return () => ((state = (Math.imul(1_664_525, state) + 1_013_904_223) >>> 0) / 2 ** 32);
}

function allocatePlayers(count) {
  const raw = WEIGHTS.map(weight => count * weight / 50);
  const result = raw.map(Math.floor);
  for (let n = count - result.reduce((a, b) => a + b, 0); n > 0; n--) {
    let best = 0;
    for (let i = 1; i < raw.length; i++) if (raw[i] - result[i] > raw[best] - result[best]) best = i;
    result[best]++;
  }
  return result;
}

// One balancing interval per simulated month. Cooldown does not override the funding limit.
export function planSOEs(metrics, current, config, availableBudgetTG, state = {}) {
  const month = state.month ?? 0;
  const lastChanged = (state.lastChanged ?? current.map(() => -1_000)).slice();
  if (metrics.length !== current.length || lastChanged.length !== current.length) throw new Error('SOE planner state length mismatch');
  const gaps = metrics.map(m => Math.max(0, (m.fundedDemandUnits ?? m.demand) + m.safetyStock - m.inventory - m.playerOutput));
  const desired = gaps.map((gap, i) => {
    let target = current[i];
    while (target < config.soePerIndustryCap && gap > target * config.soeCapacityUnits + config.soeActivationBufferUnits) target++;
    while (target > 0 && gap < (target - 0.5) * config.soeCapacityUnits - config.soeDeactivationBufferUnits) target--;
    return target;
  });
  const next = current.slice();
  const decisions = [];
  const canChange = i => month - lastChanged[i] > config.soeCooldownMonths;
  const change = (i, direction, reason) => {
    const from = next[i];
    next[i] += direction;
    decisions.push({ industry: INDUSTRIES[i], from, to: next[i], reason, forecastGapUnits: gaps[i] });
  };
  let changes = config.soeChangesPerMonth;
  while (changes) {
    const candidate = next.map((count, i) => ({ i, excess: count - desired[i] }))
      .filter(({ i, excess }) => excess > 0 && canChange(i))
      .sort((a, b) => b.excess - a.excess || a.i - b.i)[0];
    if (!candidate) break;
    change(candidate.i, -1, 'excess-capacity'); changes--;
  }
  while (changes) {
    const candidate = next.map((count, i) => ({ i, gap: gaps[i] - count * config.soeCapacityUnits }))
      .filter(({ i }) => next[i] < desired[i] && canChange(i))
      .sort((a, b) => b.gap - a.gap || a.i - b.i)[0];
    const total = next.reduce((a, b) => a + b, 0);
    if (!candidate || total >= config.soeGlobalCap || (total + 1) * config.soeMonthlyCostTG > availableBudgetTG) break;
    change(candidate.i, 1, 'unmet-funded-demand'); changes--;
  }
  // Funding is a hard limit, even when it requires a faster shutdown than the normal cooldown.
  while (next.reduce((a, b) => a + b, 0) * config.soeMonthlyCostTG > availableBudgetTG) {
    const candidate = next.map((count, i) => ({ i, gap: gaps[i] - count * config.soeCapacityUnits }))
      .filter(({ i }) => next[i] > 0)
      .sort((a, b) => a.gap - b.gap || a.i - b.i)[0];
    if (!candidate) break;
    change(candidate.i, -1, 'insufficient-soe-budget');
  }
  for (const decision of decisions) lastChanged[INDUSTRIES.indexOf(decision.industry)] = month;
  return { desired, next, decisions, lastChanged };
}

function safeTransfer(ledger, key, from, to, amount, reason) {
  const paid = Math.min(ledger.balance(from), amount);
  if (paid) ledger.transfer(key, from, to, paid, reason);
  return paid;
}

/** @param {import('../types/contracts.js').SimulationRequest} options
 *  @returns {import('../types/contracts.js').SimulationReport} */
export function runSimulation(options = {}) {
  const players = integer(options.players ?? 100, 'players', 1);
  const months = integer(options.months ?? 1, 'months', 1);
  const seed = integer(options.seed ?? 1, 'seed');
  const scenario = options.scenario ?? 'baseline';
  if (!SCENARIOS.includes(scenario)) throw new Error(`Unknown scenario: ${scenario}`);
  if (![1, 3, 6, 12].includes(months)) throw new RangeError('months must be 1, 3, 6 or 12');
  if (players > 100_000) throw new RangeError('players must be <= 100000');
  const config = validateConfig(options.config);
  const starterTotalTG = integer(players * config.starterTG, 'starter total');
  if (starterTotalTG > config.starterIssuanceCapTG) throw new RangeError('starter issuance cap exceeded');
  const random = rng(seed);
  const playerCounts = allocatePlayers(players);
  const totalIssuanceCap = integer(config.starterIssuanceCapTG + config.npcInitialBudgetTG + config.soeInitialBudgetTG, 'total issuance cap');
  const ledger = new Ledger(totalIssuanceCap);
  for (let i = 0; i < INDUSTRIES.length; i++) {
    const amount = playerCounts[i] * config.starterTG;
    if (amount) ledger.issue(`starter:${i}`, `players:${i}:starter`, amount);
  }
  if (config.npcInitialBudgetTG) ledger.issue('npc:initial', 'npc:budget', config.npcInitialBudgetTG);
  if (config.soeInitialBudgetTG) ledger.issue('soe:initial', 'soe:budget', config.soeInitialBudgetTG);
  const treasury = new SandboxTreasury();
  const inventory = INDUSTRIES.map(() => 0);
  let soe = INDUSTRIES.map(() => 0);
  let soeLastChanged = INDUSTRIES.map(() => -1_000);
  const previousPrice = INDUSTRIES.map(() => config.basePriceTG);
  const rows = [];

  for (let month = 1; month <= months; month++) {
    const npcAvailable = ledger.balance('npc:budget');
    const npcBudgets = INDUSTRIES.map((_, i) => Math.floor(npcAvailable / INDUSTRIES.length) + (i < npcAvailable % INDUSTRIES.length ? 1 : 0));
    const metrics = INDUSTRIES.map((industry, i) => {
      const normalActivity = 0.7 + random() * 0.2;
      const activity = scenario === 'inactivity' ? normalActivity * Math.max(0.1, 1 - 0.12 * (month - 1)) : normalActivity;
      let capacity = config.playerCapacityUnits;
      if (scenario === 'agriculture-oversupply' && industry === 'agriculture') capacity *= 2;
      if (scenario === 'logistics-shortage' && industry === 'logistics') capacity *= 0.25;
      const playerOutput = Math.floor(playerCounts[i] * capacity * activity);
      const normalDemand = Math.floor(players * config.demandUnitsPerPlayer / INDUSTRIES.length) + config.npcMonthlyDemandUnits;
      const demand = scenario === 'demand-spike' ? normalDemand * 2 : normalDemand;
      const fundedDemandUnits = Math.min(demand, Math.floor(npcBudgets[i] / config.basePriceTG));
      return { industry, players: playerCounts[i], activity: Number(activity.toFixed(4)), playerOutput, demand,
        fundedDemandUnits, npcBudgetAllocationTG: npcBudgets[i], safetyStock: Math.floor(fundedDemandUnits * 0.1), inventory: inventory[i] };
    });
    const plan = planSOEs(metrics, soe, config, ledger.balance('soe:budget'), { month, lastChanged: soeLastChanged });
    soe = plan.next;
    soeLastChanged = plan.lastChanged;
    const soeCost = soe.reduce((a, b) => a + b, 0) * config.soeMonthlyCostTG;
    if (soeCost) ledger.transfer(`soe:cost:${month}`, 'soe:budget', 'system:treasury', soeCost, 'finite SOE operating cost');

    const industryRows = [];
    for (let i = 0; i < INDUSTRIES.length; i++) {
      const m = metrics[i];
      const supply = m.playerOutput + soe[i] * config.soeCapacityUnits + inventory[i];
      const price = marketReference({ base: config.basePriceTG, demand: m.fundedDemandUnits, supply,
        floor: config.priceFloorTG, ceiling: config.priceCeilingTG, exponent: config.priceExponent,
        previous: previousPrice[i], maxChangeFraction: config.priceMaxChangeFraction });
      previousPrice[i] = price.priceTG;
      const buyBudget = Math.min(ledger.balance('npc:budget'), m.npcBudgetAllocationTG);
      /** @type {ReturnType<typeof matchOrders>} */
      const matched = m.fundedDemandUnits && m.playerOutput + inventory[i] ? matchOrders(
        [{ id: `npc:${month}:${i}`, owner: 'npc', quantity: m.fundedDemandUnits, priceTG: price.priceTG, budgetTG: buyBudget }],
        [{ id: `players:${month}:${i}`, owner: `players:${i}`, quantity: m.playerOutput + inventory[i], priceTG: price.priceTG }]
      ) : { fills: [], unfilledBuy: [], unfilledSell: [] };
      const grossTG = matched.fills.reduce((sum, fill) => sum + fill.totalTG, 0);
      const soldUnits = matched.fills.reduce((sum, fill) => sum + fill.quantity, 0);
      if (grossTG) ledger.transfer(`sale:${month}:${i}`, 'npc:budget', `players:${i}:earned`, grossTG, 'NPC purchase with finite budget');
      const saleTaxTG = safeTransfer(ledger, `sale-tax:${month}:${i}`, `players:${i}:earned`, 'system:treasury', basisPoints(grossTG, config.saleTaxBasisPoints), 'published sale tax');
      const marketFeeTG = safeTransfer(ledger, `market-fee:${month}:${i}`, `players:${i}:earned`, 'system:treasury', basisPoints(grossTG, config.marketFeeBasisPoints), 'published market fee');
      const operatingDueTG = Math.floor(m.players * m.activity) * config.operatingCostTGPerActivePlayer;
      const paidFromEarned = safeTransfer(ledger, `operating-earned:${month}:${i}`, `players:${i}:earned`, 'system:treasury', operatingDueTG, 'operating costs');
      const operatingPaidTG = paidFromEarned + safeTransfer(ledger, `operating-starter:${month}:${i}`, `players:${i}:starter`, 'system:treasury', operatingDueTG - paidFromEarned, 'operating costs');
      const perPlayerProfit = m.players ? Math.max(0, Math.floor((grossTG - saleTaxTG - marketFeeTG - operatingPaidTG) / m.players)) : 0;
      const incomeDueTG = incomeTax(perPlayerProfit) * m.players;
      const incomePaidTG = safeTransfer(ledger, `income-tax:${month}:${i}`, `players:${i}:earned`, 'system:treasury', incomeDueTG, 'marginal business income tax on estimated per-player profit');
      // At most one month of demand can be carried in a sector warehouse.
      const leftover = Math.max(0, m.playerOutput + inventory[i] - soldUnits);
      inventory[i] = Math.min(leftover, m.demand);
      const wasteUnits = leftover - inventory[i];
      const balanceTG = ledger.balance(`players:${i}:starter`) + ledger.balance(`players:${i}:earned`);
      const eligibleTG = config.enableSandboxEligibleEarnings ? ledger.balance(`players:${i}:earned`) : 0;
      const reserve = requiredOperatingReserve({
        nextOperatingTG: Math.floor(m.players * m.activity) * config.operatingCostTGPerActivePlayer,
        emergencyTG: m.players * config.emergencyBufferTGPerActivePlayer
      }, balanceTG, eligibleTG);
      industryRows.push({ ...m, desiredSOEs: plan.desired[i], activeSOEs: soe[i], soeOutput: soe[i] * config.soeCapacityUnits,
        supply, priceTG: price.priceTG, rawReferenceTG: price.raw, soldUnits, grossTG, saleTaxTG, marketFeeTG,
        operatingDueTG, operatingPaidTG, incomePaidTG, endingInventory: inventory[i], wasteUnits,
        balanceTG, eligibleTG, operatingReserveTG: reserve.requiredTG, candidateTG: reserve.candidateTG,
        shortageUnits: Math.max(0, m.demand - supply), unservedDemandUnits: Math.max(0, m.demand - soldUnits - soe[i] * config.soeCapacityUnits) });
    }
    const cashCollected = scenario === 'no-revenue' ? 0 : scenario === 'revenue-decline'
      ? Math.floor(config.cashCollectedCentavosPerMonth * Math.max(0, 1 - 0.25 * (month - 1)))
      : config.cashCollectedCentavosPerMonth;
    treasury.settleMonth(`cash:${month}`, cashCollected, config.cashExpensesCentavosPerMonth, config.rewardAllocationBasisPoints);
    ledger.reconcile(); treasury.reconcile();
    const eligibleCirculationTG = industryRows.reduce((sum, r) => sum + r.eligibleTG, 0);
    rows.push({ month, industries: industryRows, soeDecisions: plan.decisions,
      totalActiveSOEs: soe.reduce((a, b) => a + b, 0),
      totalShortageUnits: industryRows.reduce((sum, r) => sum + r.shortageUnits, 0),
      playerBalanceTG: industryRows.reduce((sum, r) => sum + r.balanceTG, 0),
      circulationTG: ledger.circulation(), npcRemainingTG: ledger.balance('npc:budget'),
      soeRemainingTG: ledger.balance('soe:budget'), eligibleCirculationTG,
      rewardRateCentavosPerMillionTG: treasury.quoteRate(eligibleCirculationTG, scenario === 'demand-spike' ? 0.3 : 0, config.rewardRateCapCentavosPerMillionTG),
      cash: { collectedCentavos: treasury.collectedCentavos, spentCentavos: treasury.spentCentavos,
        retainedCentavos: treasury.retainedCentavos, unpaidExpensesCentavos: treasury.unpaidExpensesCentavos,
        uncommittedCentavos: treasury.uncommittedCentavos,
        committedCentavos: treasury.committedCentavos } });
  }
  return { metadata: { players, months, seed, scenario, rulesVersion: config.version, effectiveConfig: config, simulatedOnly: true,
    realPaymentsEnabled: false, realWithdrawalsEnabled: false }, rows, audit: { ledgerEntries: ledger.entries().length,
      issuedTG: -ledger.balance('issuer'), reconciled: ledger.reconcile() } };
}
