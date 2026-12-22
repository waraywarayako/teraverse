<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class NpcSupplyService
{
    public function __construct(
        private readonly TerraGoldLedger $ledger,
        private readonly WheatInventoryCapacity $capacity,
    ) {}

    /** @return array{product: string, availableQuantity: int, unitPriceTG: int} */
    public function wheat(): array
    {
        return $this->supplyFor('wheat');
    }

    /** @return array{product: string, availableQuantity: int, unitPriceTG: int} */
    public function wheatSeeds(): array
    {
        return $this->supplyFor('wheat-seed');
    }

    /** @return array{product: string, availableQuantity: int, unitPriceTG: int} */
    private function supplyFor(string $code): array
    {
        $supply = DB::table('npc_supplies as supply')
            ->join('market_products as product', 'product.id', '=', 'supply.product_id')
            ->where('product.code', $code)
            ->first(['product.code', 'supply.available_quantity', 'supply.unit_price_tg']);
        if ($supply === null) {
            throw new RuntimeException($code === 'wheat'
                ? 'NPC wheat supply is unavailable.' : 'NPC wheat seed supply is unavailable.');
        }

        return [
            'product' => $supply->code,
            'availableQuantity' => (int) $supply->available_quantity,
            'unitPriceTG' => (int) $supply->unit_price_tg,
        ];
    }

    public function purchaseWheat(User $buyer, int $quantity, string $requestKey): object
    {
        return $this->purchase($buyer, 'wheat', $quantity, $requestKey);
    }

    public function purchaseWheatSeeds(User $buyer, int $quantity, string $requestKey): object
    {
        return $this->purchase($buyer, 'wheat-seed', $quantity, $requestKey);
    }

    private function purchase(User $buyer, string $code, int $quantity, string $requestKey): object
    {
        if ($quantity < 1 || $quantity > 1_000 || ! preg_match('/^[A-Za-z0-9_-]{8,80}$/', $requestKey)) {
            throw new RuntimeException('Invalid NPC supply purchase.');
        }
        $productId = DB::table('market_products')->where('code', $code)->value('id');
        if ($productId === null) {
            throw new RuntimeException('NPC supply product is missing.');
        }

        try {
            return DB::transaction(function () use ($buyer, $code, $productId, $quantity, $requestKey): object {
                $existing = $this->replayedPurchase($buyer, $productId, $quantity, $requestKey);
                if ($existing !== null) {
                    return $existing;
                }

                $supply = DB::table('npc_supplies')->where('product_id', $productId)->lockForUpdate()->first();
                $existing = $this->replayedPurchase($buyer, $productId, $quantity, $requestKey, true);
                if ($existing !== null) {
                    return $existing;
                }
                if ($supply === null || (int) $supply->available_quantity < $quantity) {
                    throw new RuntimeException($code === 'wheat'
                        ? 'NPC wheat stock is exhausted.' : 'NPC wheat seed stock is exhausted.');
                }
                $unitPriceTG = (int) $supply->unit_price_tg;
                if ($unitPriceTG < 1 || $unitPriceTG > 1_000_000) {
                    throw new RuntimeException('Invalid NPC supply price.');
                }
                if ($code === 'wheat-seed') {
                    $seedUnits = config('game.wheat_seed_input_units');
                    $seedCostTG = config('game.wheat_seed_cost_tg');
                    if (! is_int($seedUnits) || $seedUnits < 1 || ! is_int($seedCostTG)
                        || $unitPriceTG * $seedUnits !== $seedCostTG) {
                        throw new RuntimeException('Wheat seed price does not match the production recipe.');
                    }
                }
                $totalTG = $unitPriceTG * $quantity;
                $buyerAccount = DB::table('tg_accounts')->where('account_key', 'player:'.$buyer->id.':starter')->first();
                $systemAccount = DB::table('tg_accounts')->where('account_key', $code === 'wheat'
                    ? 'system:npc-wheat:starter' : 'system:npc-wheat-seed:starter')->first();
                if ($buyerAccount === null || $systemAccount === null) {
                    throw new RuntimeException('NPC supply TG account is missing.');
                }

                DB::table('player_inventory')->insertOrIgnore([
                    'owner_user_id' => $buyer->id,
                    'product_id' => $supply->product_id,
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                    'buy_reserved_quantity' => 0,
                ]);
                $inventory = DB::table('player_inventory')->where('owner_user_id', $buyer->id)
                    ->where('product_id', $supply->product_id)->lockForUpdate()->first();
                if ($inventory === null) {
                    throw new RuntimeException('Player inventory is unavailable.');
                }
                if ($code === 'wheat') {
                    $this->capacity->assertCanReceive((int) $inventory->quantity, $quantity,
                        (int) $inventory->buy_reserved_quantity);
                } else {
                    $limit = config('game.wheat_seed_inventory_capacity');
                    if (! is_int($limit) || $limit < 1 || $limit > 1_000_000) {
                        throw new RuntimeException('Invalid wheat seed inventory capacity.');
                    }
                    if ((int) $inventory->quantity + (int) $inventory->buy_reserved_quantity > $limit - $quantity) {
                        throw new RuntimeException('Wheat seed inventory capacity exceeded.');
                    }
                }
                $updatedInventory = DB::table('player_inventory')->where('id', $inventory->id)
                    ->where('quantity', $inventory->quantity)
                    ->where('buy_reserved_quantity', $inventory->buy_reserved_quantity)
                    ->update(['quantity' => (int) $inventory->quantity + $quantity]);
                if ($updatedInventory !== 1) {
                    throw new RuntimeException('Player inventory changed during purchase.');
                }

                $purchaseId = DB::table('npc_supply_purchases')->insertGetId([
                    'buyer_user_id' => $buyer->id,
                    'product_id' => $supply->product_id,
                    'request_key' => $requestKey,
                    'quantity' => $quantity,
                    'unit_price_tg' => $unitPriceTG,
                    'total_tg' => $totalTG,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->ledger->post('npc:'.$code.':purchase:'.$purchaseId,
                    $code === 'wheat' ? 'npc-wheat-supply' : 'npc-wheat-seed-supply', [
                        $buyerAccount->id => -$totalTG,
                        $systemAccount->id => $totalTG,
                    ], $code === 'wheat' ? 'npc-wheat-supply-1' : 'npc-wheat-seed-supply-1');

                $updatedSupply = DB::table('npc_supplies')->where('id', $supply->id)
                    ->where('available_quantity', $supply->available_quantity)
                    ->update(['available_quantity' => (int) $supply->available_quantity - $quantity, 'updated_at' => now()]);
                if ($updatedSupply !== 1) {
                    throw new RuntimeException('NPC supply stock changed during purchase.');
                }

                return DB::table('npc_supply_purchases')->where('id', $purchaseId)->first();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->replayedPurchase($buyer, $productId, $quantity, $requestKey);
            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    private function replayedPurchase(User $buyer, int $productId, int $quantity, string $requestKey,
        bool $lock = false): ?object
    {
        $query = DB::table('npc_supply_purchases')->where('buyer_user_id', $buyer->id)
            ->where('request_key', $requestKey);
        $existing = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($existing !== null && ((int) $existing->quantity !== $quantity
            || (int) $existing->product_id !== $productId)) {
            throw new RuntimeException('Supply request key was reused with different terms.');
        }

        return $existing;
    }
}
