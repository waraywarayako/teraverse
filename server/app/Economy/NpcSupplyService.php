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
        if ($quantity < 1 || $quantity > 1_000 || ! preg_match('/^[A-Za-z0-9_-]{8,80}$/', $requestKey)) {
            throw new RuntimeException('Invalid NPC supply purchase.');
        }

        try {
            return DB::transaction(function () use ($buyer, $quantity, $requestKey): object {
                $existing = $this->replayedPurchase($buyer, $quantity, $requestKey);
                if ($existing !== null) {
                    return $existing;
                }

                $wheatProductId = DB::table('market_products')->where('code', 'wheat')->value('id');
                $supply = DB::table('npc_supplies')->where('product_id', $wheatProductId)->lockForUpdate()->first();
                if ($supply === null || (int) $supply->available_quantity < $quantity) {
                    throw new RuntimeException('NPC wheat stock is exhausted.');
                }
                $unitPriceTG = (int) $supply->unit_price_tg;
                if ($unitPriceTG < 1 || $unitPriceTG > 1_000_000) {
                    throw new RuntimeException('Invalid NPC wheat price.');
                }
                $totalTG = $unitPriceTG * $quantity;
                $buyerAccount = DB::table('tg_accounts')->where('account_key', 'player:'.$buyer->id.':starter')->first();
                $systemAccount = DB::table('tg_accounts')->where('account_key', 'system:npc-wheat:starter')->first();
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
                $this->capacity->assertCanReceive((int) $inventory->quantity, $quantity,
                    (int) $inventory->buy_reserved_quantity);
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
                $this->ledger->post('npc:wheat:purchase:'.$purchaseId, 'npc-wheat-supply', [
                    $buyerAccount->id => -$totalTG,
                    $systemAccount->id => $totalTG,
                ], 'npc-wheat-supply-1');

                $updatedSupply = DB::table('npc_supplies')->where('id', $supply->id)
                    ->where('available_quantity', $supply->available_quantity)
                    ->update(['available_quantity' => (int) $supply->available_quantity - $quantity, 'updated_at' => now()]);
                if ($updatedSupply !== 1) {
                    throw new RuntimeException('NPC wheat stock changed during purchase.');
                }

                return DB::table('npc_supply_purchases')->where('id', $purchaseId)->first();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->replayedPurchase($buyer, $quantity, $requestKey);
            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    private function replayedPurchase(User $buyer, int $quantity, string $requestKey): ?object
    {
        $existing = DB::table('npc_supply_purchases')->where('buyer_user_id', $buyer->id)
            ->where('request_key', $requestKey)->first();
        if ($existing !== null && (int) $existing->quantity !== $quantity) {
            throw new RuntimeException('Supply request key was reused with different terms.');
        }

        return $existing;
    }
}
