<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarketService
{
    public function __construct(
        private readonly TerraGoldLedger $ledger,
        private readonly WheatInventoryCapacity $capacity,
        private readonly MarketTradeBlocks $tradeBlocks,
    ) {}

    public function place(User $user, string $side, string $productCode, int $unitPriceTG, int $quantity, string $requestKey): object
    {
        if (! in_array($side, ['buy', 'sell'], true) || $unitPriceTG < 1 || $unitPriceTG > 1_000_000
            || $quantity < 1 || $quantity > 1_000_000 || ! preg_match('/^[A-Za-z0-9_-]{8,80}$/', $requestKey)) {
            throw new RuntimeException('Invalid market order.');
        }

        try {
            return DB::transaction(function () use ($user, $side, $productCode, $unitPriceTG, $quantity, $requestKey): object {
                $player = DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
                if ($player === null) {
                    throw new RuntimeException('Market player is missing.');
                }

                $product = DB::table('market_products')->where('code', $productCode)->first();
                if ($product === null) {
                    throw new RuntimeException('Unknown market product.');
                }

                $existing = $this->replayedOrder($user, $side, $productCode, $unitPriceTG, $quantity, $requestKey);
                if ($existing !== null) {
                    return $existing;
                }

                $maxOrders = config('game.market_max_orders_per_hour');
                if (! is_int($maxOrders) || $maxOrders < 1 || $maxOrders > 10_000) {
                    throw new RuntimeException('Invalid market velocity rule.');
                }
                $recentOrders = DB::table('market_orders')->where('owner_user_id', $user->id)
                    ->where('created_at', '>=', now()->subHour())->count();
                if ($recentOrders >= $maxOrders) {
                    throw new RuntimeException('Market order velocity limit exceeded.');
                }

                $orderId = DB::table('market_orders')->insertGetId([
                    'owner_user_id' => $user->id,
                    'product_id' => $product->id,
                    'side' => $side,
                    'unit_price_tg' => $unitPriceTG,
                    'quantity' => $quantity,
                    'remaining_quantity' => $quantity,
                    'status' => 'open',
                    'request_key' => $requestKey,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($side === 'buy') {
                    $this->reserveBuyerCapacity($user, (int) $product->id, $quantity);
                    $this->reserveBuyerTG($user, $orderId, $unitPriceTG * $quantity);
                } else {
                    $this->reserveSellerInventory($user, (int) $product->id, $quantity);
                }

                $this->matchOrder($orderId);

                return DB::table('market_orders')->where('id', $orderId)->first();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->replayedOrder($user, $side, $productCode, $unitPriceTG, $quantity, $requestKey);
            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    private function replayedOrder(User $user, string $side, string $productCode, int $unitPriceTG, int $quantity, string $requestKey): ?object
    {
        $existing = DB::table('market_orders as market_order')
            ->join('market_products as product', 'product.id', '=', 'market_order.product_id')
            ->where('market_order.owner_user_id', $user->id)->where('market_order.request_key', $requestKey)
            ->first(['market_order.*', 'product.code as product_code']);
        if ($existing !== null && ($existing->side !== $side || $existing->product_code !== $productCode
            || (int) $existing->unit_price_tg !== $unitPriceTG || (int) $existing->quantity !== $quantity)) {
            throw new RuntimeException('Order request key was reused with different terms.');
        }
        if ($existing !== null) {
            unset($existing->product_code);
        }

        return $existing;
    }

    public function cancel(User $user, int $orderId): bool
    {
        return DB::transaction(function () use ($user, $orderId): bool {
            $order = DB::table('market_orders')->where('id', $orderId)->lockForUpdate()->first();
            if ($order === null || (int) $order->owner_user_id !== (int) $user->id) {
                throw new RuntimeException('Order not found for player.');
            }
            if ($order->status !== 'open') {
                return false;
            }

            $remaining = (int) $order->remaining_quantity;
            if ($order->side === 'buy') {
                $inventory = $this->inventory((int) $user->id, (int) $order->product_id);
                $this->updateInventory($inventory, (int) $inventory->quantity,
                    (int) $inventory->reserved_quantity, (int) $inventory->buy_reserved_quantity - $remaining);
                $free = $this->account('player:'.$user->id.':starter');
                $reserved = $this->account('player:'.$user->id.':starter:reserved');
                $amount = (int) $order->unit_price_tg * $remaining;
                $this->ledger->post('market:cancel:'.$orderId, 'market-buy-cancel', [
                    $reserved->id => -$amount, $free->id => $amount,
                ], config('game.market_rules_version'));
            } else {
                $inventory = $this->inventory((int) $user->id, (int) $order->product_id);
                $this->updateInventory($inventory, (int) $inventory->quantity,
                    (int) $inventory->reserved_quantity - $remaining, (int) $inventory->buy_reserved_quantity);
            }

            $this->updateOrder($order, $remaining, 'cancelled');

            return true;
        }, attempts: 3);
    }

    private function reserveBuyerTG(User $user, int $orderId, int $amount): void
    {
        DB::table('tg_accounts')->insertOrIgnore([
            'account_key' => 'player:'.$user->id.':starter:reserved',
            'owner_user_id' => $user->id,
            'origin' => 'starter',
            'balance_tg' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $free = $this->account('player:'.$user->id.':starter');
        $reserved = $this->account('player:'.$user->id.':starter:reserved');
        $this->ledger->post('market:reserve:'.$orderId, 'market-buy-reserve', [
            $free->id => -$amount, $reserved->id => $amount,
        ], config('game.market_rules_version'));
    }

    private function reserveBuyerCapacity(User $user, int $productId, int $quantity): void
    {
        DB::table('player_inventory')->insertOrIgnore([
            'owner_user_id' => $user->id,
            'product_id' => $productId,
            'quantity' => 0,
            'reserved_quantity' => 0,
            'buy_reserved_quantity' => 0,
        ]);
        $inventory = $this->inventory((int) $user->id, $productId);
        $this->capacity->assertCanReceive(
            (int) $inventory->quantity, $quantity, (int) $inventory->buy_reserved_quantity
        );
        $this->updateInventory($inventory, (int) $inventory->quantity,
            (int) $inventory->reserved_quantity, (int) $inventory->buy_reserved_quantity + $quantity);
    }

    private function reserveSellerInventory(User $user, int $productId, int $quantity): void
    {
        $inventory = $this->inventory((int) $user->id, $productId);
        if ((int) $inventory->quantity - (int) $inventory->reserved_quantity < $quantity) {
            throw new RuntimeException('Insufficient available inventory.');
        }
        $this->updateInventory($inventory, (int) $inventory->quantity,
            (int) $inventory->reserved_quantity + $quantity, (int) $inventory->buy_reserved_quantity);
    }

    private function matchOrder(int $orderId): void
    {
        while (true) {
            $incoming = DB::table('market_orders')->where('id', $orderId)->lockForUpdate()->first();
            if ($incoming === null || $incoming->status !== 'open') {
                return;
            }

            $opposite = DB::table('market_orders')->where('product_id', $incoming->product_id)
                ->where('side', $incoming->side === 'buy' ? 'sell' : 'buy')
                ->where('status', 'open')->where('owner_user_id', '!=', $incoming->owner_user_id);
            $blockedCounterparts = $this->tradeBlocks->blockedCounterpartIds((int) $incoming->owner_user_id);
            if ($blockedCounterparts !== []) {
                $opposite->whereNotIn('owner_user_id', $blockedCounterparts);
            }
            if ($incoming->side === 'buy') {
                $opposite->where('unit_price_tg', '<=', $incoming->unit_price_tg)->orderBy('unit_price_tg');
            } else {
                $opposite->where('unit_price_tg', '>=', $incoming->unit_price_tg)->orderByDesc('unit_price_tg');
            }
            $other = $opposite->orderBy('id')->lockForUpdate()->first();
            if ($other === null) {
                return;
            }

            $buy = $incoming->side === 'buy' ? $incoming : $other;
            $sell = $incoming->side === 'sell' ? $incoming : $other;
            $this->fill($buy, $sell, min((int) $buy->remaining_quantity, (int) $sell->remaining_quantity));
        }
    }

    private function fill(object $buy, object $sell, int $quantity): void
    {
        if ($quantity < 1 || (int) $buy->owner_user_id === (int) $sell->owner_user_id
            || (int) $buy->unit_price_tg < (int) $sell->unit_price_tg) {
            throw new RuntimeException('Invalid market fill.');
        }

        $price = (int) $sell->unit_price_tg;
        $gross = $price * $quantity;
        $saleTaxBps = config('game.sale_tax_bps');
        $marketFeeBps = config('game.market_fee_bps');
        if (! is_int($saleTaxBps) || ! is_int($marketFeeBps) || $saleTaxBps < 0
            || $marketFeeBps < 0 || $saleTaxBps + $marketFeeBps > 10_000) {
            throw new RuntimeException('Invalid market fee configuration.');
        }
        $saleTax = intdiv($gross * $saleTaxBps + 5000, 10_000);
        $marketFee = intdiv($gross * $marketFeeBps + 5000, 10_000);
        if ($saleTax + $marketFee > $gross) {
            throw new RuntimeException('Market charges exceed gross sale.');
        }
        $reservedSpend = (int) $buy->unit_price_tg * $quantity;
        $sellerInventory = $this->inventory((int) $sell->owner_user_id, (int) $sell->product_id);
        $buyerInventory = $this->inventory((int) $buy->owner_user_id, (int) $buy->product_id);
        if ((int) $buyerInventory->buy_reserved_quantity < $quantity) {
            throw new RuntimeException('Buyer capacity reservation is missing.');
        }
        $this->capacity->assertCanReceive((int) $buyerInventory->quantity, $quantity,
            (int) $buyerInventory->buy_reserved_quantity - $quantity);
        if ((int) $sellerInventory->reserved_quantity < $quantity) {
            throw new RuntimeException('Seller inventory reservation is missing.');
        }

        $fillId = DB::table('market_fills')->insertGetId([
            'buy_order_id' => $buy->id, 'sell_order_id' => $sell->id, 'product_id' => $buy->product_id,
            'quantity' => $quantity, 'unit_price_tg' => $price, 'gross_tg' => $gross,
            'sale_tax_tg' => $saleTax, 'market_fee_tg' => $marketFee,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $buyerReserved = $this->account('player:'.$buy->owner_user_id.':starter:reserved');
        $buyerFree = $this->account('player:'.$buy->owner_user_id.':starter');
        $sellerFree = $this->account('player:'.$sell->owner_user_id.':starter');
        $saleTaxAccount = $this->account('system:virtual-sale-tax');
        $marketFeeAccount = $this->account('system:virtual-market-fee');
        $this->ledger->post('market:fill:'.$fillId, 'market-fill', [
            $buyerReserved->id => -$reservedSpend,
            $buyerFree->id => $reservedSpend - $gross,
            $sellerFree->id => $gross - $saleTax - $marketFee,
            $saleTaxAccount->id => $saleTax,
            $marketFeeAccount->id => $marketFee,
        ], config('game.market_rules_version'));

        $this->updateInventory($sellerInventory, (int) $sellerInventory->quantity - $quantity,
            (int) $sellerInventory->reserved_quantity - $quantity, (int) $sellerInventory->buy_reserved_quantity);
        $this->updateInventory($buyerInventory, (int) $buyerInventory->quantity + $quantity,
            (int) $buyerInventory->reserved_quantity, (int) $buyerInventory->buy_reserved_quantity - $quantity);
        $this->updateOrder($buy, (int) $buy->remaining_quantity - $quantity,
            (int) $buy->remaining_quantity === $quantity ? 'filled' : 'open');
        $this->updateOrder($sell, (int) $sell->remaining_quantity - $quantity,
            (int) $sell->remaining_quantity === $quantity ? 'filled' : 'open');
    }

    private function account(string $key): object
    {
        $account = DB::table('tg_accounts')->where('account_key', $key)->first();
        if ($account === null) {
            $account = DB::table('tg_accounts')->where('account_key', $key)->lockForUpdate()->first();
        }
        if ($account === null) {
            throw new RuntimeException('Terra Gold account is missing.');
        }

        return $account;
    }

    private function inventory(int $ownerId, int $productId): object
    {
        $inventory = DB::table('player_inventory')->where('owner_user_id', $ownerId)
            ->where('product_id', $productId)->lockForUpdate()->first();
        if ($inventory === null) {
            throw new RuntimeException('Player inventory is missing.');
        }

        return $inventory;
    }

    private function updateInventory(object $inventory, int $quantity, int $reservedQuantity, int $buyReservedQuantity): void
    {
        if ($quantity < 0 || $reservedQuantity < 0 || $reservedQuantity > $quantity || $buyReservedQuantity < 0) {
            throw new RuntimeException('Invalid inventory balance.');
        }
        $updated = DB::table('player_inventory')->where('id', $inventory->id)
            ->where('quantity', $inventory->quantity)->where('reserved_quantity', $inventory->reserved_quantity)
            ->where('buy_reserved_quantity', $inventory->buy_reserved_quantity)
            ->update(['quantity' => $quantity, 'reserved_quantity' => $reservedQuantity,
                'buy_reserved_quantity' => $buyReservedQuantity]);
        if ($updated !== 1) {
            throw new RuntimeException('Inventory changed during market operation.');
        }
    }

    private function updateOrder(object $order, int $remaining, string $status): void
    {
        $updated = DB::table('market_orders')->where('id', $order->id)
            ->where('remaining_quantity', $order->remaining_quantity)->where('status', 'open')
            ->update(['remaining_quantity' => $remaining, 'status' => $status, 'updated_at' => now()]);
        if ($updated !== 1) {
            throw new RuntimeException('Order changed during market operation.');
        }
    }
}
