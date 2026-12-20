import { runSimulation, SCENARIOS } from './simulation.js';
import { compareSimulation, COMPARISON_METRICS } from './comparison.js';
import { readFileSync } from 'node:fs';

function parse(argv) {
  const options = {};
  let format = 'json';
  let compare = false;
  for (let i = 0; i < argv.length; i += 2) {
    const flag = argv[i];
    const value = argv[i + 1];
    if (!flag?.startsWith('--') || value === undefined) throw new Error('Use --players N --months N --seed N --scenario NAME --format json|csv');
    if (['--players', '--months', '--seed'].includes(flag)) {
      if (!/^\d+$/.test(value)) throw new Error(`${flag} requires a nonnegative integer`);
      options[flag.slice(2)] = Number(value);
    } else if (flag === '--scenario') options.scenario = value;
    else if (flag === '--format') format = value;
    else if (flag === '--config') options.config = JSON.parse(readFileSync(value, 'utf8'));
    else if (flag === '--compare') {
      if (value !== 'baseline') throw new Error('--compare currently supports baseline only');
      compare = true;
    }
    else throw new Error(`Unknown option ${flag}`);
  }
  if (!['json', 'csv'].includes(format)) throw new Error('format must be json or csv');
  if (options.scenario && !SCENARIOS.includes(options.scenario)) throw new Error(`scenario must be ${SCENARIOS.join(', ')}`);
  return { options, format, compare };
}

try {
  const { options, format, compare } = parse(process.argv.slice(2));
  if (compare) {
    const result = compareSimulation(options);
    if (format === 'json') console.log(JSON.stringify(result, null, 2));
    else {
      const columns = ['month', ...COMPARISON_METRICS.flatMap(metric => [`baseline_${metric}`, `variant_${metric}`, `delta_${metric}`])];
      console.log(columns.join(','));
      for (const month of result.months) console.log([month.month,
        ...COMPARISON_METRICS.flatMap(metric => [month.baseline[metric], month.variant[metric], month.delta[metric]])].join(','));
    }
  } else {
    const result = runSimulation(options);
    if (format === 'json') console.log(JSON.stringify(result, null, 2));
    else {
      const columns = ['month', 'industry', 'players', 'demand', 'fundedDemandUnits', 'npcBudgetAllocationTG', 'playerOutput', 'activeSOEs', 'supply', 'priceTG', 'soldUnits', 'grossTG', 'shortageUnits', 'unservedDemandUnits', 'endingInventory', 'wasteUnits', 'balanceTG', 'eligibleTG', 'candidateTG'];
      console.log(columns.join(','));
      for (const row of result.rows) for (const industry of row.industries) {
        console.log(columns.map(column => column === 'month' ? row.month : industry[column]).join(','));
      }
    }
  }
} catch (error) {
  console.error(error.message);
  process.exitCode = 1;
}
