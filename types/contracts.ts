/** Shared sandbox contract. This is simulated state, not a live wallet or payout API. */
export type IndustryId = 'agriculture' | 'mining' | 'manufacturing' | 'logistics' |
  'retail' | 'construction' | 'real-estate' | 'utilities';

export type ScenarioId = 'baseline' | 'no-revenue' | 'demand-spike' |
  'agriculture-oversupply' | 'logistics-shortage' | 'inactivity' | 'revenue-decline';

export interface SandboxConfig {
  version: string;
  starterTG: number;
  starterIssuanceCapTG: number;
  npcInitialBudgetTG: number;
  soeInitialBudgetTG: number;
  soeMonthlyCostTG: number;
  soeCapacityUnits: number;
  soePerIndustryCap: number;
  soeGlobalCap: number;
  soeChangesPerMonth: number;
  soeCooldownMonths: number;
  soeActivationBufferUnits: number;
  soeDeactivationBufferUnits: number;
  playerCapacityUnits: number;
  demandUnitsPerPlayer: number;
  npcMonthlyDemandUnits: number;
  basePriceTG: number;
  priceFloorTG: number;
  priceCeilingTG: number;
  priceExponent: number;
  priceMaxChangeFraction: number;
  saleTaxBasisPoints: number;
  marketFeeBasisPoints: number;
  operatingCostTGPerActivePlayer: number;
  emergencyBufferTGPerActivePlayer: number;
  cashCollectedCentavosPerMonth: number;
  cashExpensesCentavosPerMonth: number;
  rewardAllocationBasisPoints: number;
  rewardRateCapCentavosPerMillionTG: number;
  rewardMinimumCentavos: number;
  enableSandboxEligibleEarnings: boolean;
  realPaymentsEnabled: boolean;
  realWithdrawalsEnabled: boolean;
}

export interface SimulationRequest {
  players?: number;
  months?: 1 | 3 | 6 | 12;
  seed?: number;
  scenario?: ScenarioId;
  config?: Partial<SandboxConfig>;
}

export interface SOEDecision {
  industry: IndustryId;
  from: number;
  to: number;
  reason: 'unmet-funded-demand' | 'excess-capacity' | 'insufficient-soe-budget';
  forecastGapUnits: number;
}

export interface IndustrySnapshot {
  industry: IndustryId;
  players: number;
  activity: number;
  playerOutput: number;
  demand: number;
  fundedDemandUnits: number;
  npcBudgetAllocationTG: number;
  safetyStock: number;
  inventory: number;
  desiredSOEs: number;
  activeSOEs: number;
  soeOutput: number;
  supply: number;
  priceTG: number;
  rawReferenceTG: number;
  soldUnits: number;
  grossTG: number;
  saleTaxTG: number;
  marketFeeTG: number;
  operatingDueTG: number;
  operatingPaidTG: number;
  incomePaidTG: number;
  endingInventory: number;
  wasteUnits: number;
  balanceTG: number;
  eligibleTG: number;
  operatingReserveTG: number;
  candidateTG: number;
  shortageUnits: number;
  unservedDemandUnits: number;
}

export interface CashSnapshot {
  collectedCentavos: number;
  spentCentavos: number;
  retainedCentavos: number;
  unpaidExpensesCentavos: number;
  uncommittedCentavos: number;
  committedCentavos: number;
}

export interface MonthSnapshot {
  month: number;
  industries: IndustrySnapshot[];
  soeDecisions: SOEDecision[];
  totalActiveSOEs: number;
  totalShortageUnits: number;
  playerBalanceTG: number;
  circulationTG: number;
  npcRemainingTG: number;
  soeRemainingTG: number;
  eligibleCirculationTG: number;
  rewardRateCentavosPerMillionTG: number | null;
  cash: CashSnapshot;
}

export interface SimulationReport {
  metadata: {
    players: number;
    months: number;
    seed: number;
    scenario: ScenarioId;
    rulesVersion: string;
    effectiveConfig: Readonly<SandboxConfig>;
    simulatedOnly: true;
    realPaymentsEnabled: false;
    realWithdrawalsEnabled: false;
  };
  rows: MonthSnapshot[];
  audit: { ledgerEntries: number; issuedTG: number; reconciled: boolean };
}

export interface ComparisonMonth {
  month: number;
  baseline: Record<string, number>;
  variant: Record<string, number>;
  delta: Record<string, number>;
}

export interface ComparisonReport {
  metadata: { players: number; months: number; seed: number; baselineScenario: 'baseline';
    variantScenario: ScenarioId; baselineRulesVersion: string; variantRulesVersion: string;
    variantConfig: Readonly<SandboxConfig>; simulatedOnly: true };
  months: ComparisonMonth[];
  baselineAudit: SimulationReport['audit'];
  variantAudit: SimulationReport['audit'];
  variant: SimulationReport;
}
