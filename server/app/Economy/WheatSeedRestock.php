<?php

namespace App\Economy;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WheatSeedRestock
{
    /** @return array{maxUnits: int, depotCapUnits: int, rulesVersion: string} */
    public function terms(): array
    {
        $maxUnits = config('game.wheat_seed_restock_max_units');
        $depotCapUnits = config('game.wheat_seed_depot_cap_units');
        $rulesVersion = config('game.wheat_seed_restock_rules_version');
        if (! is_int($maxUnits) || $maxUnits < 1 || $maxUnits > 1_000_000
            || ! is_int($depotCapUnits) || $depotCapUnits < 100_000 || $depotCapUnits > 10_000_000
            || ! is_string($rulesVersion) || $rulesVersion === '') {
            throw new RuntimeException('Invalid wheat seed restock rules.');
        }

        return ['maxUnits' => $maxUnits, 'depotCapUnits' => $depotCapUnits,
            'rulesVersion' => $rulesVersion];
    }

    public function restock(int $quantity, string $requestKey, string $reason): object
    {
        if (! in_array(app()->environment(), ['local', 'testing'], true)) {
            throw new RuntimeException('Seed restock is limited to local development.');
        }
        $terms = $this->terms();
        if ($quantity < 1 || $quantity > $terms['maxUnits']
            || ! preg_match('/^[A-Za-z0-9_-]{8,80}$/', $requestKey)
            || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9 .,;:()_-]{7,119}$/', $reason)) {
            throw new RuntimeException('Invalid seed restock request.');
        }

        try {
            return DB::transaction(function () use ($quantity, $requestKey, $reason, $terms): object {
                $existing = $this->replayed($requestKey, $quantity, $reason);
                if ($existing !== null) {
                    return $existing;
                }

                $reserve = DB::table('seed_stock_reserves')->where('code', 'wheat-seed')
                    ->lockForUpdate()->first();
                if ($reserve === null) {
                    throw new RuntimeException('Wheat seed reserve is missing.');
                }
                $existing = $this->replayed($requestKey, $quantity, $reason, true);
                if ($existing !== null) {
                    return $existing;
                }
                if ((int) $reserve->remaining_quantity < $quantity) {
                    throw new RuntimeException('Wheat seed reserve is exhausted.');
                }

                $productId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
                $depot = DB::table('npc_supplies')->where('product_id', $productId)
                    ->lockForUpdate()->first();
                if ($depot === null) {
                    throw new RuntimeException('Wheat seed depot is missing.');
                }
                if ((int) $depot->available_quantity > $terms['depotCapUnits'] - $quantity) {
                    throw new RuntimeException('Wheat seed depot capacity exceeded.');
                }

                $reserveAfter = (int) $reserve->remaining_quantity - $quantity;
                $depotAfter = (int) $depot->available_quantity + $quantity;
                $updatedReserve = DB::table('seed_stock_reserves')->where('id', $reserve->id)
                    ->where('remaining_quantity', $reserve->remaining_quantity)
                    ->update(['remaining_quantity' => $reserveAfter, 'updated_at' => now()]);
                $updatedDepot = DB::table('npc_supplies')->where('id', $depot->id)
                    ->where('available_quantity', $depot->available_quantity)
                    ->update(['available_quantity' => $depotAfter, 'updated_at' => now()]);
                if ($updatedReserve !== 1 || $updatedDepot !== 1) {
                    throw new RuntimeException('Wheat seed stock changed during restock.');
                }

                $eventId = DB::table('seed_restock_events')->insertGetId([
                    'reserve_id' => $reserve->id,
                    'product_id' => $productId,
                    'request_key' => $requestKey,
                    'quantity' => $quantity,
                    'reason' => $reason,
                    'rules_version' => $terms['rulesVersion'],
                    'reserve_after' => $reserveAfter,
                    'depot_after' => $depotAfter,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return DB::table('seed_restock_events')->where('id', $eventId)->first();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->replayed($requestKey, $quantity, $reason);
            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    /** @return array{product: string, reserveRemaining: int, depotAvailable: int, restockedUnits: int, purchasedUnits: int, consumedInJobs: int, consumedOwnedSeeds: int, ownedInventoryUnits: int, reconciles: bool, latestRestockId: ?int} */
    public function status(): array
    {
        return DB::transaction(function (): array {
            $reserve = DB::table('seed_stock_reserves')->where('code', 'wheat-seed')->first();
            $productId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
            $depot = DB::table('npc_supplies')->where('product_id', $productId)->first();
            if ($reserve === null || $productId === null || $depot === null) {
                throw new RuntimeException('Wheat seed stock is missing.');
            }
            $restocked = (int) DB::table('seed_restock_events')->where('reserve_id', $reserve->id)
                ->sum('quantity');
            $purchased = (int) DB::table('npc_supply_purchases')->where('product_id', $productId)
                ->sum('quantity');
            $consumed = (int) DB::table('production_jobs')->where('input_product_id', $productId)
                ->where(function ($query): void {
                    $query->whereNull('input_source')->orWhere('input_source', 'depot');
                })
                ->sum('input_quantity');
            $consumedOwned = (int) DB::table('production_jobs')->where('input_product_id', $productId)
                ->where('input_source', 'owned')->sum('input_quantity');
            $ownedInventory = (int) DB::table('player_inventory')->where('product_id', $productId)
                ->sum('quantity');
            $latest = DB::table('seed_restock_events')->where('reserve_id', $reserve->id)
                ->orderByDesc('id')->value('id');

            return [
                'product' => 'wheat-seed',
                'reserveRemaining' => (int) $reserve->remaining_quantity,
                'depotAvailable' => (int) $depot->available_quantity,
                'restockedUnits' => $restocked,
                'purchasedUnits' => $purchased,
                'consumedInJobs' => $consumed,
                'consumedOwnedSeeds' => $consumedOwned,
                'ownedInventoryUnits' => $ownedInventory,
                'reconciles' => (int) $reserve->remaining_quantity === (int) $reserve->initial_quantity - $restocked
                    && (int) $depot->available_quantity === (int) $reserve->depot_initial_quantity
                        + $restocked - $consumed - $purchased
                    && $purchased === $consumedOwned + $ownedInventory,
                'latestRestockId' => $latest === null ? null : (int) $latest,
            ];
        });
    }

    private function replayed(string $requestKey, int $quantity, string $reason, bool $lock = false): ?object
    {
        $query = DB::table('seed_restock_events')->where('request_key', $requestKey);
        $event = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($event !== null && ((int) $event->quantity !== $quantity || $event->reason !== $reason)) {
            throw new RuntimeException('Seed restock request key was reused with different terms.');
        }

        return $event;
    }
}
