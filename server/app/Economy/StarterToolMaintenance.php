<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StarterToolMaintenance
{
    public function __construct(private readonly TerraGoldLedger $ledger) {}

    /** @return array{durabilityUses: int, rulesVersion: string} */
    public function terms(): array
    {
        $durability = config('game.starter_tool_durability_uses');
        $version = config('game.starter_tool_rules_version');
        if (! is_int($durability) || $durability < 1 || $durability > 100_000
            || ! is_string($version) || $version === '') {
            throw new RuntimeException('Invalid starter tool rules.');
        }

        return ['durabilityUses' => $durability, 'rulesVersion' => $version];
    }

    public function isWornOut(object $equipment): bool
    {
        return (int) $equipment->wear_uses >= $this->terms()['durabilityUses'];
    }

    /** @return list<array{id: int, starterSlot: int, code: string, state: string, useCount: int, wearUses: int, remainingUses: int, upkeepFundTG: int, canRepair: bool}> */
    public function forPlayer(User $user): array
    {
        $durability = $this->terms()['durabilityUses'];

        return DB::table('player_equipment as tool')
            ->leftJoin('production_workers as worker', function ($join): void {
                $join->on('worker.owner_user_id', '=', 'tool.owner_user_id')
                    ->on('worker.starter_slot', '=', 'tool.starter_slot');
            })
            ->where('tool.owner_user_id', $user->id)->orderBy('tool.starter_slot')
            ->get(['tool.*', 'worker.state as worker_state'])
            ->map(fn (object $tool): array => [
                'id' => (int) $tool->id,
                'starterSlot' => (int) $tool->starter_slot,
                'code' => $tool->code,
                'state' => $tool->state === 'usable' && (int) $tool->wear_uses >= $durability
                    ? 'worn' : $tool->state,
                'useCount' => (int) $tool->use_count,
                'wearUses' => (int) $tool->wear_uses,
                'remainingUses' => max(0, $durability - (int) $tool->wear_uses),
                'upkeepFundTG' => (int) $tool->upkeep_fund_tg,
                'canRepair' => $tool->state === 'usable' && (int) $tool->wear_uses > 0
                    && $tool->worker_state === 'idle',
            ])->values()->all();
    }

    /**
     * Restores a starter tool using only the upkeep its own wheat jobs already paid.
     */
    public function repair(User $user, int $equipmentId, string $requestKey): object
    {
        if ($equipmentId < 1 || ! preg_match('/^[A-Za-z0-9_-]{8,80}$/', $requestKey)) {
            throw new RuntimeException('Invalid tool repair request.');
        }

        try {
            return DB::transaction(function () use ($user, $equipmentId, $requestKey): object {
                $existing = $this->replayedRepair($user, $equipmentId, $requestKey);
                if ($existing !== null) {
                    return $existing;
                }
                $slot = DB::table('player_equipment')->where('id', $equipmentId)
                    ->where('owner_user_id', $user->id)->value('starter_slot');
                if ($slot === null) {
                    throw new RuntimeException('Tool not found for player.');
                }
                $worker = DB::table('production_workers')->where('owner_user_id', $user->id)
                    ->where('starter_slot', $slot)->lockForUpdate()->first();
                $equipment = DB::table('player_equipment')->where('id', $equipmentId)
                    ->lockForUpdate()->first();
                $existing = $this->replayedRepair($user, $equipmentId, $requestKey, true);
                if ($existing !== null) {
                    return $existing;
                }
                if ($worker === null || $worker->state !== 'idle') {
                    throw new RuntimeException('Hand hoe is in use; wait for the wheat job to finish.');
                }
                if ($equipment->state !== 'usable') {
                    throw new RuntimeException('This hand hoe cannot be repaired.');
                }
                if ((int) $equipment->wear_uses === 0) {
                    throw new RuntimeException('Hand hoe does not need repair.');
                }

                return $this->restore($user, $equipment, $requestKey);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->replayedRepair($user, $equipmentId, $requestKey);
            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    public function autoRepairEnabled(User $user): bool
    {
        return (bool) DB::table('users')->where('id', $user->id)->value('auto_repair_tools');
    }

    public function setAutoRepair(User $user, bool $enabled): void
    {
        DB::table('users')->where('id', $user->id)
            ->update(['auto_repair_tools' => $enabled, 'updated_at' => now()]);
    }

    /**
     * Repairs a worn tool as part of starting a job. The caller's transaction must hold the worker and tool locks.
     */
    public function repairForJob(User $user, object $equipment, int $jobId): object
    {
        // The colons keep this key outside the format players can submit.
        return $this->restore($user, $equipment, 'auto:job:'.$jobId, $jobId);
    }

    public function automaticRepairForJob(int $jobId): ?object
    {
        return DB::table('equipment_repairs')->where('production_job_id', $jobId)->first();
    }

    private function restore(User $user, object $equipment, string $requestKey, ?int $jobId = null): object
    {
        $fundTG = (int) $equipment->upkeep_fund_tg;
        $transactionId = null;
        if ($fundTG > 0) {
            $upkeepId = DB::table('tg_accounts')
                ->where('account_key', 'system:wheat-tool-upkeep:starter')->value('id');
            $repairId = DB::table('tg_accounts')
                ->where('account_key', 'system:wheat-tool-repair:starter')->value('id');
            if ($upkeepId === null || $repairId === null) {
                throw new RuntimeException('Tool repair accounts are missing.');
            }
            $transactionId = $this->ledger->post('equipment:repair:'.$equipment->id.':'.$requestKey,
                'starter-tool-repair', [$upkeepId => -$fundTG, $repairId => $fundTG],
                $this->terms()['rulesVersion']);
        }
        $updated = DB::table('player_equipment')->where('id', $equipment->id)
            ->where('wear_uses', $equipment->wear_uses)
            ->where('upkeep_fund_tg', $equipment->upkeep_fund_tg)
            ->update(['wear_uses' => 0, 'upkeep_fund_tg' => 0, 'updated_at' => now()]);
        if ($updated !== 1) {
            throw new RuntimeException('Hand hoe changed during repair.');
        }
        $repairRecordId = DB::table('equipment_repairs')->insertGetId([
            'equipment_id' => $equipment->id,
            'owner_user_id' => $user->id,
            'request_key' => $requestKey,
            'wear_uses' => $equipment->wear_uses,
            'upkeep_spent_tg' => $fundTG,
            'rules_version' => $this->terms()['rulesVersion'],
            'transaction_id' => $transactionId,
            'production_job_id' => $jobId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('equipment_repairs')->where('id', $repairRecordId)->first();
    }

    private function replayedRepair(User $user, int $equipmentId, string $requestKey, bool $lock = false): ?object
    {
        $query = DB::table('equipment_repairs')->where('owner_user_id', $user->id)
            ->where('request_key', $requestKey);
        $existing = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($existing !== null && (int) $existing->equipment_id !== $equipmentId) {
            throw new RuntimeException('Repair request key was reused with a different tool.');
        }

        return $existing;
    }
}
