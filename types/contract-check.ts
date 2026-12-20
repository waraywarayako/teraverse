import { runSimulation } from '../src/simulation.js';
import { compareSimulation } from '../src/comparison.js';
import type { SimulationReport, ComparisonReport } from './contracts.js';

const report: SimulationReport = runSimulation({ players: 100, months: 1, seed: 1 });
const comparison: ComparisonReport = compareSimulation({ players: 100, months: 1, seed: 1 });
void report;
void comparison;
