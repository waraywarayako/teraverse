<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->foreignId('input_product_id')->nullable()->constrained('market_products')->restrictOnDelete();
            $table->unsignedBigInteger('input_quantity')->nullable();
            $table->unsignedBigInteger('input_cost_tg')->nullable();
        });

        $productId = DB::table('market_products')->insertGetId([
            'code' => 'wheat-seed', 'name' => 'Wheat seed',
        ]);
        $now = now();
        DB::table('npc_supplies')->insert([
            'product_id' => $productId,
            'available_quantity' => 100_000,
            'unit_price_tg' => 5,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('tg_accounts')->insert([
            'account_key' => 'system:npc-wheat-seed:starter',
            'owner_user_id' => null,
            'origin' => 'starter',
            'balance_tg' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        if (DB::table('production_jobs')->whereNotNull('input_product_id')->exists()
            || DB::table('npc_supplies as supply')->join('market_products as product', 'product.id', '=', 'supply.product_id')
                ->where('product.code', 'wheat-seed')->where('supply.available_quantity', '!=', 100_000)->exists()
            || DB::table('tg_accounts')->where('account_key', 'system:npc-wheat-seed:starter')
                ->where('balance_tg', '!=', 0)->exists()) {
            throw new RuntimeException('Cannot roll back recorded wheat seed use.');
        }
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('input_product_id');
            $table->dropColumn(['input_quantity', 'input_cost_tg']);
        });
        $productId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        DB::table('npc_supplies')->where('product_id', $productId)->delete();
        DB::table('market_products')->where('id', $productId)->delete();
        DB::table('tg_accounts')->where('account_key', 'system:npc-wheat-seed:starter')->delete();
    }
};
