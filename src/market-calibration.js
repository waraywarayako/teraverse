import { DEFAULT_CONFIG, INDUSTRIES, integer } from './config.js';
import { runSimulation, SCENARIOS } from './simulation.js';

const DEFAULT_PLAYERS = Object.freeze([100, 1_000, 10_000, 100_000]);
const DEFAULT_SEEDS = Object.freeze([1, 7, 42]);

function range(observation, value) {
  observation.minPriceTG = observation.minPriceTG === null ? value : Math.min(observation.minPriceTG, value);
  observation.maxPriceTG = observation.maxPriceTG === null ? value : Math.max(observation.maxPriceTG, value);
}

function emptyScenario(scenario) {
  return {
    scenario, observations: 0, settledObservations: 0, soldUnits: 0,
    reference: { minPriceTG: null, maxPriceTG: null, outsideBand: 0 },
    withSales: { minPriceTG: null, maxPriceTG: null, outsideBand: 0 }
  };
}

/** Compare the aggregate agriculture price proxy with current wheat order limits.
 *  No wheat price is inferred or approved from this sector model.
 *  @param {{rulesVersion: string, minUnitPriceTG: number, maxUnitPriceTG: number}} rules
 *  @param {{players?: number[], seeds?: number[], months?: 1|3|6|12, scenarios?: string[]}} matrix
 */
export function calibrateWheatBand(rules, matrix = {}) {
  if (typeof rules?.rulesVersion !== 'string' || !rules.rulesVersion) throw new Error('Market rules version is required');
  const minimum = integer(rules.minUnitPriceTG, 'market minimum', 1);
  const maximum = integer(rules.maxUnitPriceTG, 'market maximum', minimum);
  const players = matrix.players ?? DEFAULT_PLAYERS;
  const seeds = matrix.seeds ?? DEFAULT_SEEDS;
  const months = matrix.months ?? 12;
  const scenarios = matrix.scenarios ?? SCENARIOS;
  if (!Array.isArray(players) || !players.length || !Array.isArray(seeds) || !seeds.length
      || !Array.isArray(scenarios) || !scenarios.length || ![1, 3, 6, 12].includes(months)) {
    throw new Error('Invalid calibration matrix');
  }
  for (const count of players) integer(count, 'players', 1);
  for (const seed of seeds) integer(seed, 'seed');
  for (const scenario of scenarios) if (!SCENARIOS.includes(scenario)) throw new Error(`Unknown scenario: ${scenario}`);

  const agricultureIndex = INDUSTRIES.indexOf('agriculture');
  const results = [];
  for (const scenario of scenarios) {
    const result = emptyScenario(scenario);
    for (const count of players) for (const seed of seeds) {
      const run = runSimulation({ players: count, months, seed, scenario });
      for (const month of run.rows) {
        const row = month.industries[agricultureIndex];
        const outside = row.priceTG < minimum || row.priceTG > maximum;
        result.observations++;
        range(result.reference, row.priceTG);
        if (outside) result.reference.outsideBand++;
        if (row.soldUnits > 0) {
          result.settledObservations++;
          result.soldUnits += row.soldUnits;
          range(result.withSales, row.priceTG);
          if (outside) result.withSales.outsideBand++;
        }
      }
    }
    results.push(result);
  }

  return {
    simulatedOnly: true,
    benchmark: 'agriculture-sector-price-proxy',
    limitation: 'The aggregate agriculture reference is not a wheat trade price or a live rule approval.',
    marketRulesVersion: rules.rulesVersion,
    marketBandTG: { minimum, maximum },
    sandboxRulesVersion: DEFAULT_CONFIG.version,
    sandboxReferenceBandTG: { minimum: DEFAULT_CONFIG.priceFloorTG, maximum: DEFAULT_CONFIG.priceCeilingTG },
    matrix: { players, seeds, months, scenarios },
    results
  };
}
