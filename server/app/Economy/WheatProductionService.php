<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WheatProductionService
{
    public function __construct(
        private readonly TerraGoldLedger $ledger,
        private readonly WheatInventoryCapacity $capacity,
        private readonly StarterPlotLease $leases,
        private readonly StarterToolMaintenance $tools,
        private readonly WorkerWages $wages,
    ) {}

    public function grantStarterWorkers(User $user): void
    {
        foreach ([1, 2] as $slot) {
            DB::table('production_workers')->insertOrIgnore([
                'owner_user_id' => $user->id,
                'starter_slot' => $slot,
                'state' => 'idle',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('player_equipment')->insertOrIgnore([
                'owner_user_id' => $user->id,
                'starter_slot' => $slot,
                'code' => 'hand-hoe',
                'state' => 'usable',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @return array{recipeKey: string, outputQuantity: int, costTG: int, ownedStartCostTG: int, generalOperationsCostTG: int, toolUpkeepCostTG: int, laborCostTG: int, expenseRulesVersion: string, durationMinutes: int, inputProduct: string, inputQuantity: int, inputCostTG: int, rulesVersion: string} */
    public function recipe(): array
    {
        $costTG = config('game.wheat_production_cost_tg');
        $output = config('game.wheat_production_output');
        $minutes = config('game.wheat_production_minutes');
        $seedUnits = config('game.wheat_seed_input_units');
        $seedCostTG = config('game.wheat_seed_cost_tg');
        $rulesVersion = config('game.wheat_production_rules_version');
        $toolUpkeepTG = config('game.wheat_tool_upkeep_cost_tg');
        $laborTG = config('game.wheat_labor_cost_tg');
        $expenseRulesVersion = config('game.wheat_expense_rules_version');
        if (! is_int($costTG) || $costTG < 1 || $costTG > 1_000_000
            || ! is_int($output) || $output < 1 || $output > 1_000_000
            || ! is_int($minutes) || $minutes < 1 || $minutes > 1440
            || ! is_int($seedUnits) || $seedUnits < 1 || $seedUnits > 1000
            || ! is_int($seedCostTG) || $seedCostTG < 1 || $seedCostTG >= $costTG
            || ! is_string($rulesVersion) || $rulesVersion === '') {
            throw new RuntimeException('Invalid wheat production rules.');
        }
        $operationsTG = $costTG - $seedCostTG;
        if (! is_int($toolUpkeepTG) || $toolUpkeepTG < 0 || ! is_int($laborTG) || $laborTG < 0
            || $toolUpkeepTG + $laborTG > $operationsTG
            || ! is_string($expenseRulesVersion) || $expenseRulesVersion === '') {
            throw new RuntimeException('Invalid wheat tool and labor expense rules.');
        }

        return [
            'recipeKey' => 'grow-wheat',
            'outputQuantity' => $output,
            'costTG' => $costTG,
            'ownedStartCostTG' => $operationsTG,
            'generalOperationsCostTG' => $operationsTG - $toolUpkeepTG - $laborTG,
            'toolUpkeepCostTG' => $toolUpkeepTG,
            'laborCostTG' => $laborTG,
            'expenseRulesVersion' => $expenseRulesVersion,
            'durationMinutes' => $minutes,
            'inputProduct' => 'wheat-seed',
            'inputQuantity' => $seedUnits,
            'inputCostTG' => $seedCostTG,
            'rulesVersion' => $rulesVersion,
        ];
    }

    public function start(User $user, int $workerId, string $requestKey): object
    {
        if ($workerId < 1 || ! preg_match('/^[A-Za-z0-9_-]{8,80}$/', $requestKey)) {
            throw new RuntimeException('Invalid wheat production request.');
        }
        $recipe = $this->recipe();

        try {
            return DB::transaction(function () use ($user, $workerId, $requestKey, $recipe): object {
                $existing = $this->replayedJob($user, $workerId, $requestKey);
                if ($existing !== null) {
                    return $existing;
                }

                $worker = DB::table('production_workers')->where('id', $workerId)->lockForUpdate()->first();
                if ($worker === null || (int) $worker->owner_user_id !== (int) $user->id) {
                    throw new RuntimeException('Worker not found for player.');
                }
                if ($worker->state !== 'idle') {
                    throw new RuntimeException('Worker is already busy.');
                }

                $equipment = DB::table('player_equipment')
                    ->where('owner_user_id', $user->id)
                    ->where('starter_slot', $worker->starter_slot)
                    ->lockForUpdate()->first();
                if ($equipment === null || $equipment->code !== 'hand-hoe' || $equipment->state !== 'usable') {
                    throw new RuntimeException('A usable starter hand hoe is required for this worker.');
                }
                $repairForJob = $this->tools->isWornOut($equipment);
                if ($repairForJob && ! $this->tools->autoRepairEnabled($user)) {
                    throw new RuntimeException('Hand hoe is worn out; repair it to start a job.');
                }

                $plot = DB::table('plot_leases as lease')->join('plots as plot', 'plot.id', '=', 'lease.plot_id')
                    ->where('lease.owner_user_id', $user->id)
                    ->where('lease.status', 'active')
                    ->where('lease.starts_at', '<=', now('UTC'))
                    ->where('plot.terrain', 'farmland')
                    ->orderBy('lease.id')->lockForUpdate()->first(['plot.id', 'lease.rent_paid_until']);
                if ($plot === null) {
                    throw new RuntimeException('An active owned farmland lease is required.');
                }
                if ($plot->rent_paid_until === null || now('UTC')->gt(
                    Carbon::parse($plot->rent_paid_until, 'UTC')
                        ->addDays($this->leases->rentTerms()['graceDays'])
                )) {
                    throw new RuntimeException('Farmland rent is overdue; renew the lease to start a job.');
                }

                $seedSupply = DB::table('npc_supplies as supply')
                    ->join('market_products as product', 'product.id', '=', 'supply.product_id')
                    ->where('product.code', $recipe['inputProduct'])
                    ->lockForUpdate()->first(['supply.id', 'supply.product_id',
                        'supply.available_quantity', 'supply.unit_price_tg']);
                if ($seedSupply === null) {
                    throw new RuntimeException('NPC wheat seed stock is exhausted.');
                }
                $seedInventory = DB::table('player_inventory')->where('owner_user_id', $user->id)
                    ->where('product_id', $seedSupply->product_id)->lockForUpdate()->first();
                $useOwnedSeed = $seedInventory !== null && (int) $seedInventory->quantity
                    - (int) $seedInventory->reserved_quantity >= $recipe['inputQuantity'];
                if (! $useOwnedSeed && (int) $seedSupply->available_quantity < $recipe['inputQuantity']) {
                    throw new RuntimeException('NPC wheat seed stock is exhausted.');
                }
                if (! $useOwnedSeed
                    && (int) $seedSupply->unit_price_tg * $recipe['inputQuantity'] !== $recipe['inputCostTG']) {
                    throw new RuntimeException('Wheat seed price does not match the published recipe.');
                }
                $startCostTG = $useOwnedSeed ? $recipe['ownedStartCostTG'] : $recipe['costTG'];

                $productId = DB::table('market_products')->where('code', 'wheat')->value('id');
                $free = DB::table('tg_accounts')->where('account_key', 'player:'.$user->id.':starter')->first();
                $operations = DB::table('tg_accounts')->where('account_key', 'system:wheat-production:starter')->first();
                $seedAccount = DB::table('tg_accounts')->where('account_key', 'system:npc-wheat-seed:starter')->first();
                $toolUpkeepAccount = DB::table('tg_accounts')->where('account_key', 'system:wheat-tool-upkeep:starter')->first();
                $laborAccount = DB::table('tg_accounts')->where('account_key', 'system:wheat-labor:starter')->first();
                if ($productId === null || $free === null || $operations === null || $seedAccount === null
                    || $toolUpkeepAccount === null || $laborAccount === null) {
                    throw new RuntimeException('Wheat production accounts are missing.');
                }

                $startedAt = now();
                $jobId = DB::table('production_jobs')->insertGetId([
                    'owner_user_id' => $user->id,
                    'worker_id' => $workerId,
                    'product_id' => $productId,
                    'plot_id' => $plot->id,
                    'equipment_id' => $equipment->id,
                    'input_product_id' => $seedSupply->product_id,
                    'input_quantity' => $recipe['inputQuantity'],
                    'input_cost_tg' => $recipe['inputCostTG'],
                    'input_source' => $useOwnedSeed ? 'owned' : 'depot',
                    'recipe_key' => $recipe['recipeKey'],
                    'request_key' => $requestKey,
                    'output_quantity' => $recipe['outputQuantity'],
                    'cost_tg' => $startCostTG,
                    'tool_upkeep_cost_tg' => $recipe['toolUpkeepCostTG'],
                    'labor_cost_tg' => $recipe['laborCostTG'],
                    'expense_rules_version' => $recipe['expenseRulesVersion'],
                    'rules_version' => $recipe['rulesVersion'],
                    'ready_at' => $startedAt->copy()->addMinutes($recipe['durationMinutes']),
                    'next_attempt_at' => null,
                    'completed_at' => null,
                    'status' => 'pending',
                    'created_at' => $startedAt,
                    'updated_at' => $startedAt,
                ]);
                $postings = array_filter([
                    $free->id => -$startCostTG,
                    $operations->id => $recipe['generalOperationsCostTG'],
                    $toolUpkeepAccount->id => $recipe['toolUpkeepCostTG'],
                    $laborAccount->id => $recipe['laborCostTG'],
                    $seedAccount->id => $useOwnedSeed ? 0 : $recipe['inputCostTG'],
                ], fn (int $delta): bool => $delta !== 0);
                $this->ledger->post('production:job:'.$jobId, 'wheat-production-cost',
                    $postings, $recipe['rulesVersion']);
                // Repair after the job posting so ledger accounts are always locked in the same order.
                $wearUses = (int) $equipment->wear_uses;
                $upkeepFundTG = (int) $equipment->upkeep_fund_tg;
                if ($repairForJob) {
                    $this->tools->repairForJob($user, $equipment, $jobId);
                    $wearUses = 0;
                    $upkeepFundTG = 0;
                }
                $updatedSeedStock = $useOwnedSeed
                    ? DB::table('player_inventory')->where('id', $seedInventory->id)
                        ->where('quantity', $seedInventory->quantity)
                        ->where('reserved_quantity', $seedInventory->reserved_quantity)
                        ->update(['quantity' => (int) $seedInventory->quantity - $recipe['inputQuantity']])
                    : DB::table('npc_supplies')->where('id', $seedSupply->id)
                        ->where('available_quantity', $seedSupply->available_quantity)
                        ->update(['available_quantity' => (int) $seedSupply->available_quantity - $recipe['inputQuantity'],
                            'updated_at' => now()]);
                $updatedTool = DB::table('player_equipment')->where('id', $equipment->id)
                    ->where('use_count', $equipment->use_count)
                    ->update(['use_count' => (int) $equipment->use_count + 1,
                        'wear_uses' => $wearUses + 1,
                        'upkeep_fund_tg' => $upkeepFundTG + $recipe['toolUpkeepCostTG'],
                        'updated_at' => now()]);
                $updated = DB::table('production_workers')->where('id', $workerId)
                    ->where('state', 'idle')->update(['state' => 'busy', 'updated_at' => now()]);
                if ($updatedSeedStock !== 1 || $updatedTool !== 1 || $updated !== 1) {
                    throw new RuntimeException('Worker changed during production start.');
                }

                return DB::table('production_jobs')->where('id', $jobId)->first();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->replayedJob($user, $workerId, $requestKey);
            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    public function complete(User $user, int $jobId): object
    {
        return DB::transaction(function () use ($user, $jobId): object {
            $job = DB::table('production_jobs')->where('id', $jobId)->lockForUpdate()->first();
            if ($job === null || (int) $job->owner_user_id !== (int) $user->id) {
                throw new RuntimeException('Production job not found for player.');
            }
            if ($job->status === 'completed') {
                return $job;
            }
            if ($job->status !== 'pending' || now()->lt(Carbon::parse($job->ready_at))) {
                throw new RuntimeException('Production job is not ready.');
            }
            $worker = DB::table('production_workers')->where('id', $job->worker_id)->lockForUpdate()->first();
            if ($worker === null || (int) $worker->owner_user_id !== (int) $user->id || $worker->state !== 'busy') {
                throw new RuntimeException('Production worker state is invalid.');
            }

            DB::table('player_inventory')->insertOrIgnore([
                'owner_user_id' => $user->id,
                'product_id' => $job->product_id,
                'quantity' => 0,
                'reserved_quantity' => 0,
                'buy_reserved_quantity' => 0,
            ]);
            $inventory = DB::table('player_inventory')->where('owner_user_id', $user->id)
                ->where('product_id', $job->product_id)->lockForUpdate()->first();
            if ($inventory === null) {
                throw new RuntimeException('Production inventory is missing.');
            }
            $this->capacity->assertCanReceive((int) $inventory->quantity, (int) $job->output_quantity,
                (int) $inventory->buy_reserved_quantity);
            $updatedInventory = DB::table('player_inventory')->where('id', $inventory->id)
                ->where('quantity', $inventory->quantity)
                ->where('buy_reserved_quantity', $inventory->buy_reserved_quantity)
                ->update(['quantity' => (int) $inventory->quantity + (int) $job->output_quantity]);
            $wageTG = $this->wages->creditForJob($job, $worker);
            $updatedWorker = DB::table('production_workers')->where('id', $worker->id)
                ->where('state', 'busy')->update(['state' => 'idle', 'updated_at' => now()]);
            $updatedJob = DB::table('production_jobs')->where('id', $job->id)->where('status', 'pending')
                ->update(['status' => 'completed', 'next_attempt_at' => null, 'wage_tg' => $wageTG,
                    'wage_rules_version' => $wageTG === null ? null : $this->wages->rulesVersion(),
                    'completed_at' => now(), 'updated_at' => now()]);
            if ($updatedInventory !== 1 || $updatedWorker !== 1 || $updatedJob !== 1) {
                throw new RuntimeException('Production job changed during completion.');
            }

            return DB::table('production_jobs')->where('id', $jobId)->first();
        }, attempts: 3);
    }

    /** @return array{checked: int, deferredForCapacity: int} */
    public function settleDueJobs(int $limit): array
    {
        if ($limit < 1 || $limit > 1000) {
            throw new RuntimeException('Invalid due-job batch limit.');
        }
        $cutoff = now();
        $dueJobs = DB::table('production_jobs')->where('status', 'pending')
            ->where('ready_at', '<=', $cutoff)
            ->where(function ($query) use ($cutoff): void {
                $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $cutoff);
            })
            ->orderBy('next_attempt_at')->orderBy('ready_at')->orderBy('id')
            ->limit($limit)->get(['id', 'owner_user_id']);

        $deferred = 0;
        foreach ($dueJobs as $job) {
            $user = User::find($job->owner_user_id);
            if ($user === null) {
                throw new RuntimeException('Production job owner is missing.');
            }
            try {
                $this->complete($user, (int) $job->id);
            } catch (RuntimeException $exception) {
                if ($exception->getMessage() !== 'Wheat inventory capacity exceeded.') {
                    throw $exception;
                }
                DB::table('production_jobs')->where('id', $job->id)->where('status', 'pending')
                    ->update(['next_attempt_at' => now()->addMinutes(5), 'updated_at' => now()]);
                $deferred++;
            }
        }

        return ['checked' => $dueJobs->count(), 'deferredForCapacity' => $deferred];
    }

    private function replayedJob(User $user, int $workerId, string $requestKey): ?object
    {
        $existing = DB::table('production_jobs')->where('owner_user_id', $user->id)
            ->where('request_key', $requestKey)->first();
        if ($existing !== null && (int) $existing->worker_id !== $workerId) {
            throw new RuntimeException('Production request key was reused with different terms.');
        }

        return $existing;
    }
}
