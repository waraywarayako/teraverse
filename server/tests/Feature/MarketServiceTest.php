<?php

namespace Tests\Feature;

use App\Economy\MarketService;
use App\Economy\MarketTradeBlocks;
use App\Economy\NpcSupplyService;
use App\Economy\TerraGoldLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class MarketServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_crossing_orders_settle_inventory_tg_tax_and_price_improvement_once(): void
    {
        [$seller, $buyer] = $this->playersWithWheat();
        $market = app(MarketService::class);
        $sell = $market->place($seller, 'sell', 'wheat', 10, 10, 'sell-wheat-001');
        $this->assertSame('open', $sell->status);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $seller->id, 'quantity' => 20, 'reserved_quantity' => 10,
        ]);

        $buy = $market->place($buyer, 'buy', 'wheat', 12, 10, 'buy-wheat-001');
        $this->assertSame('filled', $buy->status);
        $this->assertDatabaseHas('market_orders', ['id' => $sell->id, 'status' => 'filled', 'remaining_quantity' => 0]);
        $this->assertDatabaseHas('market_fills', [
            'buy_order_id' => $buy->id, 'sell_order_id' => $sell->id, 'quantity' => 10,
            'unit_price_tg' => 10, 'gross_tg' => 100, 'sale_tax_tg' => 2, 'market_fee_tg' => 1,
        ]);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $seller->id, 'quantity' => 10, 'reserved_quantity' => 0,
        ]);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $buyer->id, 'quantity' => 10, 'reserved_quantity' => 0,
        ]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:virtual-sale-tax', 'balance_tg' => 2]);
        $this->assertDatabaseHas('tg_accounts', ['account_key' => 'system:virtual-market-fee', 'balance_tg' => 1]);
        $ledger = app(TerraGoldLedger::class);
        $this->assertSame(100_097, $ledger->starterBalance($seller));
        $this->assertSame(99_900, $ledger->starterBalance($buyer));
        $this->assertSame(0, $ledger->reservedStarterBalance($buyer));
        $this->assertSame(0, $ledger->statement($buyer)['eligibleTG']);
        $this->assertTrue($ledger->reconcile());

        $replayed = $market->place($buyer, 'buy', 'wheat', 12, 10, 'buy-wheat-001');
        $this->assertSame($buy->id, $replayed->id);
        $this->assertDatabaseCount('market_fills', 1);
        $this->assertDatabaseCount('tg_transactions', 4);
    }

    public function test_insufficient_funds_or_stock_rolls_back_orders_and_reservations(): void
    {
        [$seller, $buyer] = $this->playersWithWheat();
        $market = app(MarketService::class);

        try {
            $market->place($buyer, 'buy', 'wheat', 200, 501, 'too-expensive');
            $this->fail('Expected insufficient TG.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Insufficient Terra Gold balance.', $exception->getMessage());
        }
        try {
            $market->place($seller, 'sell', 'wheat', 10, 21, 'too-much-stock');
            $this->fail('Expected insufficient stock.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Insufficient available inventory.', $exception->getMessage());
        }

        $this->assertDatabaseCount('market_orders', 0);
        $this->assertDatabaseCount('market_fills', 0);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $seller->id, 'quantity' => 20, 'reserved_quantity' => 0,
        ]);
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_self_trade_is_skipped_and_cancellation_releases_both_reservations(): void
    {
        [$seller] = $this->playersWithWheat();
        $market = app(MarketService::class);
        $sell = $market->place($seller, 'sell', 'wheat', 10, 5, 'self-sell-001');
        $buy = $market->place($seller, 'buy', 'wheat', 12, 5, 'self-buy-001');

        $this->assertSame('open', $buy->status);
        $this->assertDatabaseCount('market_fills', 0);
        $this->assertSame(99_940, app(TerraGoldLedger::class)->starterBalance($seller));
        $this->assertSame(60, app(TerraGoldLedger::class)->reservedStarterBalance($seller));
        $this->assertTrue($market->cancel($seller, (int) $buy->id));
        $this->assertFalse($market->cancel($seller, (int) $buy->id));
        $this->assertTrue($market->cancel($seller, (int) $sell->id));
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $seller->id, 'quantity' => 20, 'reserved_quantity' => 0,
        ]);
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($seller));
        $this->assertSame(0, app(TerraGoldLedger::class)->reservedStarterBalance($seller));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_partial_fill_and_cancellation_preserve_remaining_stock(): void
    {
        [$seller, $buyer] = $this->playersWithWheat();
        $market = app(MarketService::class);
        $sell = $market->place($seller, 'sell', 'wheat', 10, 10, 'partial-sell-1');
        $market->place($buyer, 'buy', 'wheat', 10, 6, 'partial-buy-01');

        $this->assertDatabaseHas('market_orders', ['id' => $sell->id, 'status' => 'open', 'remaining_quantity' => 4]);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $seller->id, 'quantity' => 14, 'reserved_quantity' => 4,
        ]);
        $this->assertTrue($market->cancel($seller, (int) $sell->id));
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $seller->id, 'quantity' => 14, 'reserved_quantity' => 0,
        ]);
        $this->assertDatabaseCount('market_fills', 1);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_resting_buy_matches_a_new_sell_at_the_sellers_ask(): void
    {
        [$seller, $buyer] = $this->playersWithWheat();
        $market = app(MarketService::class);
        $buy = $market->place($buyer, 'buy', 'wheat', 12, 3, 'resting-buy-01');
        $this->assertSame('open', $buy->status);
        $this->assertSame(36, app(TerraGoldLedger::class)->reservedStarterBalance($buyer));

        $sell = $market->place($seller, 'sell', 'wheat', 10, 3, 'incoming-sell');
        $this->assertSame('filled', $sell->status);
        $this->assertDatabaseHas('market_orders', ['id' => $buy->id, 'status' => 'filled']);
        $this->assertDatabaseHas('market_fills', [
            'buy_order_id' => $buy->id, 'sell_order_id' => $sell->id,
            'unit_price_tg' => 10, 'gross_tg' => 30, 'sale_tax_tg' => 1, 'market_fee_tg' => 0,
        ]);
        $this->assertSame(99_970, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertSame(0, app(TerraGoldLedger::class)->reservedStarterBalance($buyer));
        $this->assertSame(100_029, app(TerraGoldLedger::class)->starterBalance($seller));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_invalid_fee_rules_roll_back_a_crossing_order(): void
    {
        [$seller, $buyer] = $this->playersWithWheat();
        $market = app(MarketService::class);
        $market->place($seller, 'sell', 'wheat', 10, 2, 'fee-sell-001');
        config()->set('game.sale_tax_bps', 10_000);

        try {
            $market->place($buyer, 'buy', 'wheat', 10, 2, 'fee-buy-0001');
            $this->fail('Expected invalid fee configuration.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Invalid wheat market rules.', $exception->getMessage());
        }

        $this->assertDatabaseCount('market_orders', 1);
        $this->assertDatabaseCount('market_fills', 0);
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_open_buy_orders_cannot_reserve_the_same_tg_twice(): void
    {
        [, $buyer] = $this->playersWithWheat();
        $market = app(MarketService::class);
        $first = $market->place($buyer, 'buy', 'wheat', 200, 300, 'reserve-first-1');
        $this->assertSame('open', $first->status);
        $this->assertSame(40_000, app(TerraGoldLedger::class)->starterBalance($buyer));
        $statement = app(TerraGoldLedger::class)->statement($buyer);
        $this->assertSame(100_000, $statement['totalTG']);
        $this->assertSame(40_000, $statement['starterTG']);
        $this->assertSame(60_000, $statement['reservedTG']);
        $this->assertSame(0, $statement['eligibleTG']);
        $this->assertSame('player:'.$buyer->id.':starter:reserved', $statement['entries'][2]['accountKey']);

        try {
            $market->place($buyer, 'buy', 'wheat', 200, 300, 'reserve-second');
            $this->fail('Expected a second reservation to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Insufficient Terra Gold balance.', $exception->getMessage());
        }
        $this->assertDatabaseCount('market_orders', 1);
        $this->assertSame(60_000, app(TerraGoldLedger::class)->reservedStarterBalance($buyer));
        $this->assertTrue($market->cancel($buyer, (int) $first->id));
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_buyer_capacity_rejects_fill_without_charging_or_moving_stock(): void
    {
        [$seller, $buyer] = $this->playersWithWheat();
        config()->set('game.wheat_inventory_capacity', 3);
        $market = app(MarketService::class);
        $sell = $market->place($seller, 'sell', 'wheat', 10, 5, 'capacity-sell-01');

        try {
            $market->place($buyer, 'buy', 'wheat', 10, 4, 'capacity-buy-01');
            $this->fail('Expected wheat capacity limit.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Wheat inventory capacity exceeded.', $exception->getMessage());
        }

        $this->assertDatabaseCount('market_orders', 1);
        $this->assertDatabaseCount('market_fills', 0);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $seller->id, 'quantity' => 20, 'reserved_quantity' => 5,
        ]);
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($buyer));
        $this->assertSame(0, app(TerraGoldLedger::class)->reservedStarterBalance($buyer));

        $buy = $market->place($buyer, 'buy', 'wheat', 10, 3, 'capacity-buy-02');
        $this->assertSame('filled', $buy->status);
        $this->assertDatabaseHas('market_orders', ['id' => $sell->id, 'remaining_quantity' => 2]);
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $buyer->id, 'quantity' => 3]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_buy_order_reserves_storage_until_fill_or_cancellation(): void
    {
        [$seller, $buyer] = $this->playersWithWheat();
        config()->set('game.wheat_inventory_capacity', 5);
        $market = app(MarketService::class);
        $buy = $market->place($buyer, 'buy', 'wheat', 10, 4, 'storage-buy-01');
        $this->assertSame('open', $buy->status);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $buyer->id, 'quantity' => 0, 'buy_reserved_quantity' => 4,
        ]);

        try {
            app(NpcSupplyService::class)->purchaseWheat($buyer, 2, 'storage-npc-01');
            $this->fail('Expected reserved storage to block a depot purchase.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Wheat inventory capacity exceeded.', $exception->getMessage());
        }
        $this->assertDatabaseCount('npc_supply_purchases', 0);
        $this->assertDatabaseHas('npc_supplies', ['available_quantity' => 10_000]);

        $market->place($seller, 'sell', 'wheat', 10, 2, 'storage-sell-1');
        $this->assertDatabaseHas('market_orders', ['id' => $buy->id, 'remaining_quantity' => 2, 'status' => 'open']);
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $buyer->id, 'quantity' => 2, 'buy_reserved_quantity' => 2,
        ]);
        $this->assertTrue($market->cancel($buyer, (int) $buy->id));
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $buyer->id, 'quantity' => 2, 'buy_reserved_quantity' => 0,
        ]);
        app(NpcSupplyService::class)->purchaseWheat($buyer, 3, 'storage-npc-02');
        $this->assertDatabaseHas('player_inventory', [
            'owner_user_id' => $buyer->id, 'quantity' => 5, 'buy_reserved_quantity' => 0,
        ]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_hourly_order_limit_counts_cancellations_but_allows_replay(): void
    {
        [, $buyer] = $this->playersWithWheat();
        config()->set('game.market_max_orders_per_hour', 2);
        $market = app(MarketService::class);
        $first = $market->place($buyer, 'buy', 'wheat', 10, 1, 'velocity-buy-01');
        $this->assertTrue($market->cancel($buyer, (int) $first->id));
        $market->place($buyer, 'buy', 'wheat', 10, 1, 'velocity-buy-02');
        $this->assertSame($first->id, $market->place($buyer, 'buy', 'wheat', 10, 1, 'velocity-buy-01')->id);

        try {
            $market->place($buyer, 'buy', 'wheat', 10, 1, 'velocity-buy-03');
            $this->fail('Expected the hourly market order limit.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Market order velocity limit exceeded.', $exception->getMessage());
        }
        $this->assertDatabaseCount('market_orders', 2);
        $this->assertSame(10, app(TerraGoldLedger::class)->reservedStarterBalance($buyer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());

        $this->travel(61)->minutes();
        $third = $market->place($buyer, 'buy', 'wheat', 10, 1, 'velocity-buy-03');
        $this->assertSame('open', $third->status);
        $this->assertDatabaseCount('market_orders', 3);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_published_price_and_quantity_limits_reject_new_orders_but_preserve_replay(): void
    {
        [, $buyer] = $this->playersWithWheat();
        $market = app(MarketService::class);
        foreach ([[201, 1, 'price-too-high'], [10, 1_001, 'quantity-too-high']] as [$price, $quantity, $key]) {
            try {
                $market->place($buyer, 'buy', 'wheat', $price, $quantity, $key);
                $this->fail('Expected a published wheat market limit.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Order is outside published wheat market limits.', $exception->getMessage());
            }
        }
        $this->assertDatabaseCount('market_orders', 0);
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($buyer));

        $valid = $market->place($buyer, 'buy', 'wheat', 20, 1, 'versioned-price-1');
        config()->set('game.wheat_market_max_unit_price_tg', 10);
        $this->assertSame($valid->id, $market->place($buyer, 'buy', 'wheat', 20, 1, 'versioned-price-1')->id);
        try {
            $market->place($buyer, 'buy', 'wheat', 20, 1, 'new-price-key');
            $this->fail('Expected the new order to follow the current ceiling.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Order is outside published wheat market limits.', $exception->getMessage());
        }
        $this->assertDatabaseCount('market_orders', 1);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_recorded_related_pair_cannot_match_but_other_buyer_can(): void
    {
        [$seller, $relatedBuyer] = $this->playersWithWheat();
        $otherBuyer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($otherBuyer);
        $blocks = app(MarketTradeBlocks::class);
        $blocks->block($seller, $relatedBuyer, 'Linked test accounts');
        $blocks->block($relatedBuyer, $seller, 'Linked test accounts');
        $this->assertDatabaseCount('market_trade_blocks', 1);

        $market = app(MarketService::class);
        $relatedBuy = $market->place($relatedBuyer, 'buy', 'wheat', 10, 2, 'linked-buy-01');
        $sell = $market->place($seller, 'sell', 'wheat', 10, 2, 'linked-sell-01');
        $this->assertSame('open', $relatedBuy->status);
        $this->assertSame('open', $sell->status);
        $this->assertDatabaseCount('market_fills', 0);

        $otherBuy = $market->place($otherBuyer, 'buy', 'wheat', 10, 2, 'other-buy-01');
        $this->assertSame('filled', $otherBuy->status);
        $this->assertDatabaseHas('market_orders', ['id' => $relatedBuy->id, 'status' => 'open']);
        $this->assertDatabaseHas('market_fills', [
            'buy_order_id' => $otherBuy->id, 'sell_order_id' => $sell->id, 'quantity' => 2,
        ]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_replayed_key_cannot_change_terms_and_another_player_cannot_cancel(): void
    {
        [$seller, $buyer] = $this->playersWithWheat();
        $market = app(MarketService::class);
        $order = $market->place($seller, 'sell', 'wheat', 10, 2, 'protected-sell');

        try {
            $market->place($seller, 'sell', 'wheat', 11, 2, 'protected-sell');
            $this->fail('Expected reused request key to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Order request key was reused with different terms.', $exception->getMessage());
        }
        try {
            $market->cancel($buyer, (int) $order->id);
            $this->fail('Expected foreign cancellation to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Order not found for player.', $exception->getMessage());
        }
        $this->assertDatabaseHas('market_orders', ['id' => $order->id, 'status' => 'open']);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    /** @return array{User, User} */
    private function playersWithWheat(): array
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($seller);
        $ledger->issueStarter($buyer);
        DB::table('player_inventory')->insert([
            'owner_user_id' => $seller->id,
            'product_id' => DB::table('market_products')->where('code', 'wheat')->value('id'),
            'quantity' => 20,
            'reserved_quantity' => 0,
        ]);

        return [$seller, $buyer];
    }
}
