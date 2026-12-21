<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $capacity = config('game.wheat_inventory_capacity');
        if (! is_int($capacity) || $capacity < 1 || $capacity > 1_000_000_000) {
            throw new RuntimeException('Invalid wheat inventory capacity rule.');
        }

        $openBuys = DB::table('market_orders')->where('side', 'buy')->where('status', 'open')
            ->select(['owner_user_id', 'product_id'])
            ->selectRaw('SUM(remaining_quantity) AS reserved_quantity')
            ->groupBy(['owner_user_id', 'product_id'])->get();
        foreach ($openBuys as $buy) {
            $inventory = DB::table('player_inventory')->where('owner_user_id', $buy->owner_user_id)
                ->where('product_id', $buy->product_id)->first();
            if ((int) $buy->reserved_quantity > $capacity - (int) ($inventory->quantity ?? 0)) {
                throw new RuntimeException('Existing buy orders exceed wheat inventory capacity; resolve them before migration.');
            }
        }

        Schema::table('player_inventory', function (Blueprint $table): void {
            $table->unsignedBigInteger('buy_reserved_quantity')->default(0);
        });
        Schema::table('market_orders', function (Blueprint $table): void {
            $table->index(['owner_user_id', 'created_at'], 'market_orders_owner_created_at_index');
        });

        foreach ($openBuys as $buy) {
            DB::table('player_inventory')->insertOrIgnore([
                'owner_user_id' => $buy->owner_user_id,
                'product_id' => $buy->product_id,
                'quantity' => 0,
                'reserved_quantity' => 0,
                'buy_reserved_quantity' => 0,
            ]);
            DB::table('player_inventory')->where('owner_user_id', $buy->owner_user_id)
                ->where('product_id', $buy->product_id)
                ->update(['buy_reserved_quantity' => (int) $buy->reserved_quantity]);
        }
    }

    public function down(): void
    {
        if (DB::table('player_inventory')->where('buy_reserved_quantity', '>', 0)->exists()) {
            throw new RuntimeException('Cannot discard open buy order capacity reservations.');
        }
        Schema::table('market_orders', function (Blueprint $table): void {
            $table->dropIndex('market_orders_owner_created_at_index');
        });
        Schema::table('player_inventory', function (Blueprint $table): void {
            $table->dropColumn('buy_reserved_quantity');
        });
    }
};
