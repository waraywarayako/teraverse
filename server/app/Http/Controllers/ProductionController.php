<?php

namespace App\Http\Controllers;

use App\Economy\NpcSupplyService;
use App\Economy\StarterToolMaintenance;
use App\Economy\WheatInventoryCapacity;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;

class ProductionController extends Controller
{
    public function __construct(
        private readonly WheatProductionService $production,
        private readonly WheatInventoryCapacity $capacity,
        private readonly NpcSupplyService $supply,
        private readonly StarterToolMaintenance $tools,
    ) {}

    public function state(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->tokenCan('game:read')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $workers = DB::table('production_workers')->where('owner_user_id', $user->id)
            ->orderBy('starter_slot')->get(['id', 'starter_slot', 'state', 'wages_earned_tg'])
            ->map(fn (object $worker): array => [
                'id' => (int) $worker->id,
                'starterSlot' => (int) $worker->starter_slot,
                'state' => $worker->state,
                'wagesEarnedTG' => (int) $worker->wages_earned_tg,
            ])->all();
        $jobs = DB::table('production_jobs')->where('owner_user_id', $user->id)
            ->orderByDesc('id')->limit(20)->get()->map(fn (object $job): array => $this->publicJob($job))->all();
        $wheatProductId = DB::table('market_products')->where('code', 'wheat')->value('id');
        $inventory = DB::table('player_inventory')->where('owner_user_id', $user->id)
            ->where('product_id', $wheatProductId)->first();
        $seedProductId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        $seedInventory = DB::table('player_inventory')->where('owner_user_id', $user->id)
            ->where('product_id', $seedProductId)->first();

        return response()->json([
            'recipe' => $this->production->recipe(),
            'wheatSeedSupply' => $this->supply->wheatSeeds(),
            'ownedWheatSeeds' => [
                'quantity' => (int) ($seedInventory->quantity ?? 0),
                'capacity' => config('game.wheat_seed_inventory_capacity'),
            ],
            'workers' => $workers,
            'equipment' => $this->tools->forPlayer($user),
            'toolTerms' => $this->tools->terms(),
            'toolSettings' => ['autoRepair' => $this->tools->autoRepairEnabled($user)],
            'jobs' => $jobs,
            'wheatInventory' => [
                'quantity' => (int) ($inventory->quantity ?? 0),
                'reservedQuantity' => (int) ($inventory->reserved_quantity ?? 0),
                'buyReservedQuantity' => (int) ($inventory->buy_reserved_quantity ?? 0),
                'capacity' => $this->capacity->limit(),
            ],
        ]);
    }

    public function start(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $this->canPlay($user)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->all()), ['workerId', 'requestKey']) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }
        $validated = $request->validate([
            'workerId' => ['required', 'integer', 'min:1'],
            'requestKey' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,80}$/'],
        ]);

        try {
            $job = $this->production->start($user, $validated['workerId'], $validated['requestKey']);
        } catch (RuntimeException $exception) {
            return $this->knownFailure($exception);
        }

        $repair = $this->tools->automaticRepairForJob((int) $job->id);

        return response()->json([
            'job' => $this->publicJob($job),
            'automaticRepair' => $repair === null ? null : $this->publicRepair($repair),
        ]);
    }

    public function complete(Request $request, int $job): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $this->canPlay($user)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if ($request->all() !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }

        try {
            $completed = $this->production->complete($user, $job);
        } catch (RuntimeException $exception) {
            return $this->knownFailure($exception);
        }

        return response()->json(['job' => $this->publicJob($completed)]);
    }

    public function repair(Request $request, int $equipment): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $this->canPlay($user)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->all()), ['requestKey']) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }
        $validated = $request->validate([
            'requestKey' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,80}$/'],
        ]);

        try {
            $repair = $this->tools->repair($user, $equipment, $validated['requestKey']);
        } catch (RuntimeException $exception) {
            return $this->knownFailure($exception);
        }

        return response()->json(['repair' => $this->publicRepair($repair)]);
    }

    public function updateToolSettings(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $this->canPlay($user)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->all()), ['autoRepair']) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }
        $request->validate(['autoRepair' => ['required', 'boolean']]);
        $this->tools->setAutoRepair($user, $request->boolean('autoRepair'));

        return response()->json(['toolSettings' => ['autoRepair' => $this->tools->autoRepairEnabled($user)]]);
    }

    private function canPlay(User $user): bool
    {
        return $user->currentAccessToken() instanceof PersonalAccessToken && $user->tokenCan('game:play');
    }

    private function knownFailure(RuntimeException $exception): JsonResponse
    {
        if (in_array($exception->getMessage(), ['Worker not found for player.', 'Production job not found for player.',
            'Tool not found for player.'], true)) {
            return response()->json(['message' => 'Not found.'], 404);
        }
        if (in_array($exception->getMessage(), [
            'Worker is already busy.', 'Production job is not ready.',
            'Insufficient Terra Gold balance.', 'Production request key was reused with different terms.',
            'Wheat inventory capacity exceeded.',
            'An active owned farmland lease is required.',
            'Farmland rent is overdue; renew the lease to start a job.',
            'A usable starter hand hoe is required for this worker.',
            'Hand hoe is worn out; repair it to start a job.',
            'Hand hoe is in use; wait for the wheat job to finish.',
            'This hand hoe cannot be repaired.', 'Hand hoe does not need repair.',
            'Repair request key was reused with a different tool.',
            'NPC wheat seed stock is exhausted.',
        ], true)) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        throw $exception;
    }

    /** @return array{id: int, equipmentId: int, wearUses: int, upkeepSpentTG: int, playerChargeTG: int, rulesVersion: string, repairedAt: string} */
    private function publicRepair(object $repair): array
    {
        return [
            'id' => (int) $repair->id,
            'equipmentId' => (int) $repair->equipment_id,
            'wearUses' => (int) $repair->wear_uses,
            'upkeepSpentTG' => (int) $repair->upkeep_spent_tg,
            'playerChargeTG' => 0,
            'rulesVersion' => $repair->rules_version,
            'repairedAt' => $repair->created_at,
        ];
    }

    /** @return array{id: int, workerId: int, plotId: ?int, equipmentId: ?int, inputProductId: ?int, inputQuantity: ?int, inputCostTG: ?int, inputSource: ?string, toolUpkeepCostTG: ?int, laborCostTG: ?int, expenseRulesVersion: ?string, wageTG: ?int, wageRulesVersion: ?string, recipeKey: string, status: string, costTG: int, outputQuantity: int, rulesVersion: string, readyAt: string, nextAttemptAt: ?string, completedAt: ?string} */
    private function publicJob(object $job): array
    {
        return [
            'id' => (int) $job->id,
            'workerId' => (int) $job->worker_id,
            'plotId' => $job->plot_id === null ? null : (int) $job->plot_id,
            'equipmentId' => $job->equipment_id === null ? null : (int) $job->equipment_id,
            'inputProductId' => $job->input_product_id === null ? null : (int) $job->input_product_id,
            'inputQuantity' => $job->input_quantity === null ? null : (int) $job->input_quantity,
            'inputCostTG' => $job->input_cost_tg === null ? null : (int) $job->input_cost_tg,
            'inputSource' => $job->input_source,
            'toolUpkeepCostTG' => $job->tool_upkeep_cost_tg === null ? null : (int) $job->tool_upkeep_cost_tg,
            'laborCostTG' => $job->labor_cost_tg === null ? null : (int) $job->labor_cost_tg,
            'expenseRulesVersion' => $job->expense_rules_version,
            'wageTG' => $job->wage_tg === null ? null : (int) $job->wage_tg,
            'wageRulesVersion' => $job->wage_rules_version,
            'recipeKey' => $job->recipe_key,
            'status' => $job->status,
            'costTG' => (int) $job->cost_tg,
            'outputQuantity' => (int) $job->output_quantity,
            'rulesVersion' => $job->rules_version,
            'readyAt' => $job->ready_at,
            'nextAttemptAt' => $job->next_attempt_at,
            'completedAt' => $job->completed_at,
        ];
    }
}
