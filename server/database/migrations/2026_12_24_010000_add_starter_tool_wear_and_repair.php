<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('player_equipment', function (Blueprint $table): void {
            $table->unsignedBigInteger('wear_uses')->default(0);
            $table->unsignedBigInteger('upkeep_fund_tg')->default(0);
        });

        // Only jobs that already paid versioned upkeep count as wear; earlier uses never funded a repair.
        $fundedUses = DB::table('production_jobs')->whereNotNull('equipment_id')
            ->whereNotNull('expense_rules_version')->groupBy('equipment_id')
            ->selectRaw('equipment_id, count(*) as uses, sum(tool_upkeep_cost_tg) as upkeep_tg')->get();
        foreach ($fundedUses as $usage) {
            DB::table('player_equipment')->where('id', $usage->equipment_id)
                ->update(['wear_uses' => (int) $usage->uses, 'upkeep_fund_tg' => (int) $usage->upkeep_tg]);
        }

        Schema::create('equipment_repairs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('equipment_id')->constrained('player_equipment')->restrictOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('request_key', 80);
            $table->unsignedBigInteger('wear_uses');
            $table->unsignedBigInteger('upkeep_spent_tg');
            $table->string('rules_version', 64);
            $table->foreignId('transaction_id')->nullable()->constrained('tg_transactions')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['owner_user_id', 'request_key']);
            $table->index('created_at');
        });

        DB::table('tg_accounts')->insert([
            'account_key' => 'system:wheat-tool-repair:starter',
            'owner_user_id' => null,
            'origin' => 'starter',
            'balance_tg' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (DB::table('equipment_repairs')->exists()) {
            throw new RuntimeException('Cannot roll back recorded tool repairs.');
        }
        Schema::dropIfExists('equipment_repairs');
        Schema::table('player_equipment', function (Blueprint $table): void {
            $table->dropColumn(['wear_uses', 'upkeep_fund_tg']);
        });
        DB::table('tg_accounts')->where('account_key', 'system:wheat-tool-repair:starter')->delete();
    }
};
