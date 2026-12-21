<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_workers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('starter_slot');
            $table->string('state', 16)->default('idle');
            $table->timestamps();
            $table->unique(['owner_user_id', 'starter_slot']);
        });

        Schema::create('production_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('worker_id')->constrained('production_workers')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('market_products')->restrictOnDelete();
            $table->string('recipe_key', 64);
            $table->string('request_key', 80);
            $table->unsignedBigInteger('output_quantity');
            $table->unsignedBigInteger('cost_tg');
            $table->string('rules_version', 64);
            $table->timestamp('ready_at');
            $table->timestamp('completed_at')->nullable();
            $table->string('status', 16);
            $table->timestamps();
            $table->unique(['owner_user_id', 'request_key']);
            $table->index(['owner_user_id', 'status', 'ready_at']);
        });

        $now = now();
        DB::table('tg_accounts')->insert([
            'account_key' => 'system:wheat-production:starter',
            'owner_user_id' => null,
            'origin' => 'starter',
            'balance_tg' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('users')->orderBy('id')->chunkById(500, function ($users) use ($now): void {
            $rows = [];
            foreach ($users as $user) {
                foreach ([1, 2] as $slot) {
                    $rows[] = [
                        'owner_user_id' => $user->id,
                        'starter_slot' => $slot,
                        'state' => 'idle',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
            if ($rows !== []) {
                DB::table('production_workers')->insert($rows);
            }
        });
    }

    public function down(): void
    {
        if (DB::table('production_jobs')->exists()) {
            throw new RuntimeException('Cannot roll back recorded production jobs.');
        }
        Schema::dropIfExists('production_jobs');
        Schema::dropIfExists('production_workers');
        DB::table('tg_accounts')->where('account_key', 'system:wheat-production:starter')->delete();
    }
};
