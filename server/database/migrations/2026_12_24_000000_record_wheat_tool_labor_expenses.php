<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $accountKeys = ['system:wheat-tool-upkeep:starter', 'system:wheat-labor:starter'];

    public function up(): void
    {
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->unsignedBigInteger('tool_upkeep_cost_tg')->nullable();
            $table->unsignedBigInteger('labor_cost_tg')->nullable();
            $table->string('expense_rules_version', 40)->nullable();
        });
        Schema::table('player_equipment', function (Blueprint $table): void {
            $table->unsignedBigInteger('use_count')->default(0);
        });

        $usesByEquipment = DB::table('production_jobs')->whereNotNull('equipment_id')
            ->groupBy('equipment_id')->selectRaw('equipment_id, count(*) as uses')->get();
        foreach ($usesByEquipment as $usage) {
            DB::table('player_equipment')->where('id', $usage->equipment_id)
                ->update(['use_count' => (int) $usage->uses]);
        }

        $now = now();
        foreach ($this->accountKeys as $accountKey) {
            DB::table('tg_accounts')->insert([
                'account_key' => $accountKey,
                'owner_user_id' => null,
                'origin' => 'starter',
                'balance_tg' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (DB::table('production_jobs')->whereNotNull('expense_rules_version')->exists()
            || DB::table('tg_accounts')->whereIn('account_key', $this->accountKeys)
                ->where('balance_tg', '!=', 0)->exists()) {
            throw new RuntimeException('Cannot roll back recorded wheat tool and labor expenses.');
        }
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->dropColumn(['tool_upkeep_cost_tg', 'labor_cost_tg', 'expense_rules_version']);
        });
        Schema::table('player_equipment', function (Blueprint $table): void {
            $table->dropColumn('use_count');
        });
        DB::table('tg_accounts')->whereIn('account_key', $this->accountKeys)->delete();
    }
};
