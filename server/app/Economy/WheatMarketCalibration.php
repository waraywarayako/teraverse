<?php

namespace App\Economy;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WheatMarketCalibration
{
    public function __construct(
        private readonly WheatProductionService $production,
        private readonly WheatMarketRules $marketRules,
        private readonly NpcSupplyService $supply,
        private readonly WheatMarketHistory $history,
        private readonly StarterPlotLease $leases,
        private readonly StarterToolMaintenance $tools,
        private readonly WorkerWages $wages,
    ) {}

    /** @return array<string, mixed> */
    public function report(int $periodDays, ?int $batchesPerRentTerm = null,
        ?int $toolCostTGPerBatch = null, ?int $laborCostTGPerBatch = null): array
    {
        if (($batchesPerRentTerm !== null && ($batchesPerRentTerm < 1 || $batchesPerRentTerm > 1_000_000))
            || ($toolCostTGPerBatch !== null && ($toolCostTGPerBatch < 0 || $toolCostTGPerBatch > 1_000_000))
            || ($laborCostTGPerBatch !== null && ($laborCostTGPerBatch < 0 || $laborCostTGPerBatch > 1_000_000))) {
            throw new RuntimeException('Invalid wheat calibration cost assumptions.');
        }
        $recipe = $this->production->recipe();
        $rules = $this->marketRules->describe();
        $depot = $this->supply->wheat();
        $history = $this->history->daily($periodDays);
        $rent = $this->leases->rentTerms();
        $rentMilliTGPerBatch = $batchesPerRentTerm === null ? null
            : intdiv($rent['costTG'] * 1000 + $batchesPerRentTerm - 1, $batchesPerRentTerm);
        $scenarioInputsProvided = $rentMilliTGPerBatch !== null
            && $toolCostTGPerBatch !== null && $laborCostTGPerBatch !== null;
        $scenarioCostMilliTG = $scenarioInputsProvided
            ? $recipe['costTG'] * 1000 + $rentMilliTGPerBatch
                + $toolCostTGPerBatch * 1000 + $laborCostTGPerBatch * 1000
            : null;

        $fillCount = 0;
        $volume = 0;
        $grossTG = 0;
        $lowPrice = null;
        $highPrice = null;
        foreach ($history['days'] as $day) {
            $fillCount += $day['fillCount'];
            $volume += $day['volume'];
            $grossTG += $day['grossTG'];
            $lowPrice = $lowPrice === null ? $day['lowUnitPriceTG'] : min($lowPrice, $day['lowUnitPriceTG']);
            $highPrice = $highPrice === null ? $day['highUnitPriceTG'] : max($highPrice, $day['highUnitPriceTG']);
        }
        $weightedPrice = $volume > 0 ? intdiv($grossTG, $volume) : null;

        $references = [
            'marketMinimum' => $rules['minUnitPriceTG'],
            'depotPrice' => $depot['unitPriceTG'],
            'marketMaximum' => $rules['maxUnitPriceTG'],
        ];
        if ($weightedPrice !== null) {
            $references['observedWeighted'] = $weightedPrice;
        }

        $quotes = [];
        foreach ($references as $reference => $unitPriceTG) {
            $gross = $unitPriceTG * $recipe['outputQuantity'];
            $saleTax = intdiv($gross * $rules['saleTaxBps'] + 5000, 10_000);
            $marketFee = intdiv($gross * $rules['marketFeeBps'] + 5000, 10_000);
            $canSettle = $saleTax + $marketFee <= $gross;
            $net = $canSettle ? $gross - $saleTax - $marketFee : null;
            $quotes[] = [
                'reference' => $reference,
                'unitPriceTG' => $unitPriceTG,
                'withinMarketBand' => $unitPriceTG >= $rules['minUnitPriceTG']
                    && $unitPriceTG <= $rules['maxUnitPriceTG'],
                'settlementPossible' => $canSettle,
                'grossTG' => $gross,
                'saleTaxTG' => $saleTax,
                'marketFeeTG' => $marketFee,
                'sellerNetTG' => $net,
                'afterRecipeCostTG' => $net === null ? null : $net - $recipe['costTG'],
                'afterScenarioCostMilliTG' => $net === null || $scenarioCostMilliTG === null
                    ? null : $net * 1000 - $scenarioCostMilliTG,
            ];
        }

        return [
            'product' => 'wheat',
            'periodDays' => $periodDays,
            'fromDate' => $history['fromDate'],
            'throughDate' => $history['throughDate'],
            'recipe' => $recipe,
            'costScenario' => [
                'recipeChargeTG' => $recipe['costTG'],
                'seedCostTG' => $recipe['inputCostTG'],
                'operationsChargeTG' => $recipe['ownedStartCostTG'],
                'recipeToolUpkeepTG' => $recipe['toolUpkeepCostTG'],
                'recipeLaborTG' => $recipe['laborCostTG'],
                'recipeGeneralOperationsTG' => $recipe['generalOperationsCostTG'],
                'hypotheticalToolLaborIsAdditional' => true,
                'landRentTGPerTerm' => $rent['costTG'],
                'landRentDaysPerTerm' => $rent['days'],
                'batchesPerRentTerm' => $batchesPerRentTerm,
                'landRentMilliTGPerBatch' => $rentMilliTGPerBatch,
                'toolCostTGPerBatch' => $toolCostTGPerBatch,
                'laborCostTGPerBatch' => $laborCostTGPerBatch,
                'scenarioCostMilliTGPerBatch' => $scenarioCostMilliTG,
                'scenarioInputsProvided' => $scenarioInputsProvided,
                'stillUnpriced' => ['utilities', 'transport', 'storage', 'spoilage', 'unsold stock'],
            ],
            'marketRulesVersion' => $rules['rulesVersion'],
            'saleTaxBps' => $rules['saleTaxBps'],
            'marketFeeBps' => $rules['marketFeeBps'],
            'depot' => $depot,
            'seedDepot' => $this->supply->wheatSeeds(),
            'paidRentActivity' => $this->paidRentActivity($periodDays),
            'recordedJobExpenses' => $this->recordedJobExpenses($periodDays),
            'toolMaintenance' => $this->toolMaintenance($periodDays),
            'workerWages' => $this->workerWages($periodDays),
            'observedFills' => [
                'fillCount' => $fillCount,
                'volume' => $volume,
                'grossTG' => $grossTG,
                'lowUnitPriceTG' => $lowPrice,
                'highUnitPriceTG' => $highPrice,
                'weightedUnitPriceTG' => $weightedPrice,
            ],
            'batchQuotes' => $quotes,
        ];
    }

    /** @return array{jobsStarted: int, toolUpkeepTG: int, laborTG: int, toolUpkeepMilliTGPerJob: ?int, laborMilliTGPerJob: ?int, expenseRulesVersions: list<string>, starterToolUses: int, starterToolsUsed: int} */
    private function recordedJobExpenses(int $periodDays): array
    {
        $from = now('UTC')->startOfDay()->subDays($periodDays - 1);
        $rows = DB::table('production_jobs')->where('recipe_key', 'grow-wheat')
            ->whereNotNull('expense_rules_version')->where('created_at', '>=', $from)
            ->groupBy('expense_rules_version')->orderBy('expense_rules_version')
            ->get(['expense_rules_version', DB::raw('COUNT(*) as jobs'),
                DB::raw('SUM(tool_upkeep_cost_tg) as tool_tg'), DB::raw('SUM(labor_cost_tg) as labor_tg')]);
        $jobs = (int) $rows->sum('jobs');
        $toolTG = (int) $rows->sum('tool_tg');
        $laborTG = (int) $rows->sum('labor_tg');
        $tools = DB::table('player_equipment')->where('code', 'hand-hoe')->where('use_count', '>', 0)
            ->selectRaw('COUNT(*) as tools, COALESCE(SUM(use_count), 0) as uses')->first();

        return [
            'jobsStarted' => $jobs,
            'toolUpkeepTG' => $toolTG,
            'laborTG' => $laborTG,
            'toolUpkeepMilliTGPerJob' => $jobs === 0 ? null : intdiv($toolTG * 1000, $jobs),
            'laborMilliTGPerJob' => $jobs === 0 ? null : intdiv($laborTG * 1000, $jobs),
            'expenseRulesVersions' => $rows->pluck('expense_rules_version')->values()->all(),
            'starterToolUses' => (int) $tools->uses,
            'starterToolsUsed' => (int) $tools->tools,
        ];
    }

    /** @return array{durabilityUses: int, rulesVersion: string, repairs: int, automaticRepairs: int, repairedUses: int, upkeepSpentTG: int, wornOutTools: int, upkeepHeldForToolsTG: int, upkeepAccountTG: int, reconciles: bool} */
    private function toolMaintenance(int $periodDays): array
    {
        $terms = $this->tools->terms();
        $repairs = DB::table('equipment_repairs')
            ->where('created_at', '>=', now('UTC')->startOfDay()->subDays($periodDays - 1))
            ->selectRaw('COUNT(*) as repairs, COUNT(production_job_id) as automatic, COALESCE(SUM(wear_uses), 0) as uses, COALESCE(SUM(upkeep_spent_tg), 0) as spent')
            ->first();
        $heldTG = (int) DB::table('player_equipment')->sum('upkeep_fund_tg');
        $accountTG = (int) DB::table('tg_accounts')
            ->where('account_key', 'system:wheat-tool-upkeep:starter')->value('balance_tg');

        return [
            'durabilityUses' => $terms['durabilityUses'],
            'rulesVersion' => $terms['rulesVersion'],
            'repairs' => (int) $repairs->repairs,
            'automaticRepairs' => (int) $repairs->automatic,
            'repairedUses' => (int) $repairs->uses,
            'upkeepSpentTG' => (int) $repairs->spent,
            'wornOutTools' => DB::table('player_equipment')
                ->where('wear_uses', '>=', $terms['durabilityUses'])->count(),
            'upkeepHeldForToolsTG' => $heldTG,
            'upkeepAccountTG' => $accountTG,
            'reconciles' => $heldTG === $accountTG,
        ];
    }

    /** @return array{rulesVersion: string, jobsPaid: int, wagesTG: int, wagesEarnedByWorkersTG: int, wagesAccountTG: int, reconciles: bool} */
    private function workerWages(int $periodDays): array
    {
        $paid = DB::table('production_jobs')->where('wage_tg', '>', 0)
            ->where('completed_at', '>=', now('UTC')->startOfDay()->subDays($periodDays - 1))
            ->selectRaw('COUNT(*) as jobs, COALESCE(SUM(wage_tg), 0) as wages')->first();
        $earnedTG = (int) DB::table('production_workers')->sum('wages_earned_tg');
        $accountTG = (int) DB::table('tg_accounts')
            ->where('account_key', 'system:worker-wages:starter')->value('balance_tg');

        return [
            'rulesVersion' => $this->wages->rulesVersion(),
            'jobsPaid' => (int) $paid->jobs,
            'wagesTG' => (int) $paid->wages,
            'wagesEarnedByWorkersTG' => $earnedTG,
            'wagesAccountTG' => $accountTG,
            'reconciles' => $earnedTG === $accountTG,
        ];
    }

    /** @return array{completedTerms: int, paidRentTG: int, wheatJobsStarted: int, jobsPerTermMilli: ?int, paidRentMilliTGPerJob: ?int, sampleLimit: int, sampleTruncated: bool} */
    private function paidRentActivity(int $periodDays): array
    {
        $sampleLimit = 500;
        $now = now('UTC');
        $from = $now->copy()->startOfDay()->subDays($periodDays - 1);
        $terms = DB::table('plot_lease_renewals as renewal')
            ->join('plot_leases as lease', function (JoinClause $join): void {
                $join->on('lease.id', '=', 'renewal.lease_id')
                    ->on('lease.owner_user_id', '=', 'renewal.owner_user_id');
            })
            ->leftJoin('production_jobs as job', function (JoinClause $join): void {
                $join->on('job.plot_id', '=', 'lease.plot_id')
                    ->on('job.owner_user_id', '=', 'renewal.owner_user_id')
                    ->on('job.created_at', '>=', 'renewal.period_start')
                    ->on('job.created_at', '<', 'renewal.paid_until')
                    ->where('job.recipe_key', '=', 'grow-wheat');
            })
            ->where('renewal.paid_until', '>=', $from)
            ->where('renewal.paid_until', '<=', $now)
            ->groupBy('renewal.id', 'renewal.amount_tg', 'renewal.paid_until')
            ->orderByDesc('renewal.paid_until')->orderByDesc('renewal.id')
            ->limit($sampleLimit + 1)
            ->get(['renewal.id', 'renewal.amount_tg', 'renewal.paid_until', DB::raw('COUNT(job.id) as wheat_jobs')]);
        $sampleTruncated = $terms->count() > $sampleLimit;
        $paidRentTG = 0;
        $wheatJobsStarted = 0;
        foreach ($terms->take($sampleLimit) as $term) {
            $paidRentTG += (int) $term->amount_tg;
            $wheatJobsStarted += (int) $term->wheat_jobs;
        }
        $completedTerms = min($terms->count(), $sampleLimit);

        return [
            'completedTerms' => $completedTerms,
            'paidRentTG' => $paidRentTG,
            'wheatJobsStarted' => $wheatJobsStarted,
            'jobsPerTermMilli' => $completedTerms === 0 ? null
                : intdiv($wheatJobsStarted * 1000, $completedTerms),
            'paidRentMilliTGPerJob' => $wheatJobsStarted === 0 ? null
                : intdiv($paidRentTG * 1000 + $wheatJobsStarted - 1, $wheatJobsStarted),
            'sampleLimit' => $sampleLimit,
            'sampleTruncated' => $sampleTruncated,
        ];
    }
}
