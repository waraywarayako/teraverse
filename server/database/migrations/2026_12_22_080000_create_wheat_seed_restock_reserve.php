<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seed_stock_reserves', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->unsignedBigInteger('initial_quantity');
            $table->unsignedBigInteger('remaining_quantity');
            $table->unsignedBigInteger('depot_initial_quantity');
            $table->timestamps();
        });

        Schema::create('seed_restock_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reserve_id')->constrained('seed_stock_reserves')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('market_products')->restrictOnDelete();
            $table->string('request_key', 80)->unique();
            $table->unsignedBigInteger('quantity');
            $table->string('reason', 120);
            $table->string('rules_version', 64);
            $table->unsignedBigInteger('reserve_after');
            $table->unsignedBigInteger('depot_after');
            $table->timestamps();
        });

        DB::table('seed_stock_reserves')->insert([
            'code' => 'wheat-seed',
            'initial_quantity' => 1_000_000,
            'remaining_quantity' => 1_000_000,
            'depot_initial_quantity' => 100_000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (DB::table('seed_restock_events')->exists()
            || DB::table('seed_stock_reserves')->whereColumn('remaining_quantity', '!=', 'initial_quantity')->exists()) {
            throw new RuntimeException('Cannot roll back recorded seed reserve movements.');
        }
        Schema::dropIfExists('seed_restock_events');
        Schema::dropIfExists('seed_stock_reserves');
    }
};
