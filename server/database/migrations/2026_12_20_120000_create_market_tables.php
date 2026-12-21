<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_products', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 100);
        });

        Schema::create('player_inventory', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('market_products')->restrictOnDelete();
            $table->unsignedBigInteger('quantity')->default(0);
            $table->unsignedBigInteger('reserved_quantity')->default(0);
            $table->unique(['owner_user_id', 'product_id']);
        });

        Schema::create('market_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('market_products')->restrictOnDelete();
            $table->string('side', 4);
            $table->unsignedBigInteger('unit_price_tg');
            $table->unsignedBigInteger('quantity');
            $table->unsignedBigInteger('remaining_quantity');
            $table->string('status', 16);
            $table->string('request_key', 80);
            $table->unique(['owner_user_id', 'request_key']);
            $table->index(['product_id', 'side', 'status', 'unit_price_tg']);
            $table->timestamps();
        });

        Schema::create('market_fills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('buy_order_id')->constrained('market_orders')->restrictOnDelete();
            $table->foreignId('sell_order_id')->constrained('market_orders')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('market_products')->restrictOnDelete();
            $table->unsignedBigInteger('quantity');
            $table->unsignedBigInteger('unit_price_tg');
            $table->unsignedBigInteger('gross_tg');
            $table->unsignedBigInteger('sale_tax_tg');
            $table->unsignedBigInteger('market_fee_tg');
            $table->timestamps();
        });

        DB::table('market_products')->insert(['code' => 'wheat', 'name' => 'Wheat']);
        $now = now();
        DB::table('tg_accounts')->insert([
            ['account_key' => 'system:virtual-sale-tax', 'owner_user_id' => null, 'origin' => 'virtual-tax', 'balance_tg' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['account_key' => 'system:virtual-market-fee', 'owner_user_id' => null, 'origin' => 'virtual-fee', 'balance_tg' => 0, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        if (DB::table('market_orders')->exists()) {
            throw new RuntimeException('Cannot roll back recorded market orders.');
        }
        Schema::dropIfExists('market_fills');
        Schema::dropIfExists('market_orders');
        Schema::dropIfExists('player_inventory');
        Schema::dropIfExists('market_products');
        DB::table('tg_accounts')->whereIn('account_key', ['system:virtual-sale-tax', 'system:virtual-market-fee'])->delete();
    }
};
