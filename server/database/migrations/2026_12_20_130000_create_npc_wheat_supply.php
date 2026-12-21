<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('npc_supplies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained('market_products')->restrictOnDelete();
            $table->unsignedBigInteger('available_quantity');
            $table->unsignedBigInteger('unit_price_tg');
            $table->timestamps();
        });

        Schema::create('npc_supply_purchases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('buyer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('market_products')->restrictOnDelete();
            $table->string('request_key', 80);
            $table->unsignedBigInteger('quantity');
            $table->unsignedBigInteger('unit_price_tg');
            $table->unsignedBigInteger('total_tg');
            $table->unique(['buyer_user_id', 'request_key']);
            $table->timestamps();
        });

        $now = now();
        DB::table('tg_accounts')->insert([
            'account_key' => 'system:npc-wheat:starter',
            'owner_user_id' => null,
            'origin' => 'starter',
            'balance_tg' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('npc_supplies')->insert([
            'product_id' => DB::table('market_products')->where('code', 'wheat')->value('id'),
            'available_quantity' => 10_000,
            'unit_price_tg' => 10,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        if (DB::table('npc_supply_purchases')->exists()) {
            throw new RuntimeException('Cannot roll back recorded NPC supply purchases.');
        }
        Schema::dropIfExists('npc_supply_purchases');
        Schema::dropIfExists('npc_supplies');
        DB::table('tg_accounts')->where('account_key', 'system:npc-wheat:starter')->delete();
    }
};
