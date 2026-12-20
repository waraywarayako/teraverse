import { runSimulation } from './simulation.js';

const METRICS = Object.freeze([
  'circulationTG', 'playerBalanceTG', 'totalActiveSOEs', 'totalShortageUnits',
  'totalUnservedDemandUnits', 'npcRemainingTG', 'soeRemainingTG',
  'eligibleCirculationTG', 'candidateTG', 'averagePriceTG',
  'uncommittedCashCentavos', 'unpaidCashExpensesCentavos'
]);

function summary(row) {
  return {
    month: row.month,
    circulationTG: row.circulationTG,
    playerBalanceTG: row.playerBalanceTG,
    totalActiveSOEs: row.totalActiveSOEs,
    totalShortageUnits: row.totalShortageUnits,
    totalUnservedDemandUnits: row.industries.reduce((sum, industry) => sum + industry.unservedDemandUnits, 0),
    npcRemainingTG: row.npcRemainingTG,
    soeRemainingTG: row.soeRemainingTG,
    eligibleCirculationTG: row.eligibleCirculationTG,
    candidateTG: row.industries.reduce((sum, industry) => sum + industry.candidateTG, 0),
    averagePriceTG: Number((row.industries.reduce((sum, industry) => sum + industry.priceTG, 0) / row.industries.length).toFixed(2)),
    uncommittedCashCentavos: row.cash.uncommittedCentavos,
    unpaidCashExpensesCentavos: row.cash.unpaidExpensesCentavos
  };
}

// Both runs use the same population, horizon and random seed. Only the selected scenario/config differs.
/** @param {import('../types/contracts.js').SimulationRequest} options
 *  @returns {import('../types/contracts.js').ComparisonReport} */
export function compareSimulation(options = {}) {
  const baseline = runSimulation({ players: options.players, months: options.months, seed: options.seed });
  const variant = runSimulation(options);
  const months = baseline.rows.map((baseRow, index) => {
    const base = summary(baseRow);
    const changed = summary(variant.rows[index]);
    const delta = { month: base.month };
    for (const key of METRICS) delta[key] = Number((changed[key] - base[key]).toFixed(2));
    return { month: base.month, baseline: base, variant: changed, delta };
  });
  return { metadata: { players: variant.metadata.players, months: variant.metadata.months,
    seed: variant.metadata.seed, baselineScenario: 'baseline', variantScenario: variant.metadata.scenario,
    baselineRulesVersion: baseline.metadata.rulesVersion, variantRulesVersion: variant.metadata.rulesVersion,
    variantConfig: variant.metadata.effectiveConfig, simulatedOnly: true },
    months, baselineAudit: baseline.audit, variantAudit: variant.audit, variant };
}

export const COMPARISON_METRICS = METRICS;
