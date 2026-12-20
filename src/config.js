export const INDUSTRIES = Object.freeze([
  'agriculture', 'mining', 'manufacturing', 'logistics',
  'retail', 'construction', 'real-estate', 'utilities'
]);

/** @type {Readonly<import('../types/contracts.js').SandboxConfig>} */
export const DEFAULT_CONFIG = Object.freeze({
  version: 'sandbox-1',
  starterTG: 100_000,
  starterIssuanceCapTG: 10_000_000_000,
  npcInitialBudgetTG: 25_000_000,
  soeInitialBudgetTG: 2_000_000,
  soeMonthlyCostTG: 1_000,
  soeCapacityUnits: 100,
  soePerIndustryCap: 10,
  soeGlobalCap: 80,
  soeChangesPerMonth: 3,
  soeCooldownMonths: 1,
  soeActivationBufferUnits: 25,
  soeDeactivationBufferUnits: 25,
  playerCapacityUnits: 100,
  demandUnitsPerPlayer: 40,
  npcMonthlyDemandUnits: 2_000,
  basePriceTG: 20,
  priceFloorTG: 5,
  priceCeilingTG: 100,
  priceExponent: 0.8,
  priceMaxChangeFraction: 0.2,
  saleTaxBasisPoints: 200,
  marketFeeBasisPoints: 100,
  operatingCostTGPerActivePlayer: 100,
  emergencyBufferTGPerActivePlayer: 200,
  cashCollectedCentavosPerMonth: 0,
  cashExpensesCentavosPerMonth: 0,
  rewardAllocationBasisPoints: 3_000,
  rewardRateCapCentavosPerMillionTG: 20_000,
  rewardMinimumCentavos: 10_000,
  enableSandboxEligibleEarnings: false,
  realPaymentsEnabled: false,
  realWithdrawalsEnabled: false
});

export function integer(value, name, min = 0) {
  if (!Number.isSafeInteger(value) || value < min) throw new RangeError(`${name} must be a safe integer >= ${min}`);
  return value;
}

/** @param {Partial<import('../types/contracts.js').SandboxConfig>} input
 *  @returns {Readonly<import('../types/contracts.js').SandboxConfig>} */
export function validateConfig(input = {}) {
  const allowed = new Set(Object.keys(DEFAULT_CONFIG));
  for (const key of Object.keys(input)) if (!allowed.has(key)) throw new Error(`Unknown config key: ${key}`);
  const c = { ...DEFAULT_CONFIG, ...input };
  for (const [key, value] of Object.entries(c)) {
    if (typeof DEFAULT_CONFIG[key] === 'number' && !['priceExponent', 'priceMaxChangeFraction'].includes(key)) integer(value, key);
  }
  for (const key of ['priceExponent', 'priceMaxChangeFraction']) {
    if (!Number.isFinite(c[key]) || c[key] < 0 || c[key] > 1) throw new RangeError(`${key} must be between 0 and 1`);
  }
  if (typeof c.version !== 'string' || !c.version) throw new Error('version is required');
  for (const key of ['enableSandboxEligibleEarnings', 'realPaymentsEnabled', 'realWithdrawalsEnabled']) {
    if (typeof c[key] !== 'boolean') throw new TypeError(`${key} must be boolean`);
  }
  if (c.realPaymentsEnabled || c.realWithdrawalsEnabled) throw new Error('Real-money features are disabled in this build');
  if (c.priceFloorTG > c.basePriceTG || c.basePriceTG > c.priceCeilingTG) throw new Error('Price bounds must include base price');
  for (const key of ['basePriceTG', 'priceFloorTG', 'soeCapacityUnits', 'playerCapacityUnits']) integer(c[key], key, 1);
  if (c.soePerIndustryCap > 10 || c.soeGlobalCap > 80 || c.soeChangesPerMonth > 80) throw new RangeError('SOE limits exceed sandbox maximum');
  if (c.soeCooldownMonths > 12 || c.soeActivationBufferUnits > 1_000_000 || c.soeDeactivationBufferUnits > 1_000_000) throw new RangeError('SOE smoothing limits exceed sandbox maximum');
  if (c.priceCeilingTG > 1_000_000 || c.playerCapacityUnits > 1_000_000 || c.soeCapacityUnits > 1_000_000) throw new RangeError('price or capacity exceeds sandbox maximum');
  for (const key of ['soeMonthlyCostTG', 'operatingCostTGPerActivePlayer', 'emergencyBufferTGPerActivePlayer', 'rewardRateCapCentavosPerMillionTG']) {
    if (c[key] > 1_000_000_000) throw new RangeError(`${key} exceeds sandbox maximum`);
  }
  for (const key of ['demandUnitsPerPlayer', 'npcMonthlyDemandUnits']) {
    if (c[key] > 1_000_000) throw new RangeError(`${key} exceeds sandbox maximum`);
  }
  for (const key of ['starterTG', 'starterIssuanceCapTG', 'npcInitialBudgetTG', 'soeInitialBudgetTG', 'cashCollectedCentavosPerMonth', 'cashExpensesCentavosPerMonth']) {
    if (c[key] > 1_000_000_000_000) throw new RangeError(`${key} exceeds sandbox maximum`);
  }
  if (c.soeGlobalCap > INDUSTRIES.length * c.soePerIndustryCap) throw new Error('SOE global cap exceeds industry slots');
  for (const key of ['saleTaxBasisPoints', 'marketFeeBasisPoints', 'rewardAllocationBasisPoints']) {
    if (c[key] > 10_000) throw new RangeError(`${key} cannot exceed 100%`);
  }
  return Object.freeze(c);
}
