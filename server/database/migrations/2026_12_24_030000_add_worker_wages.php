<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_workers', function (Blueprint $table): void {
            $table->unsignedBigInteger('wages_earned_tg')->default(0);
        });
        // Null means the job has not finished or finished before wages existed.
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->unsignedBigInteger('wage_tg')->nullable();
            $table->string('wage_rules_version', 40)->nullable();
        });
        DB::table('tg_accounts')->insert([
            'account_key' => 'system:worker-wages:starter',
            'owner_user_id' => null,
            'origin' => 'starter',
            'balance_tg' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (DB::table('production_jobs')->where('wage_tg', '>', 0)->exists()
            || DB::table('tg_accounts')->where('account_key', 'system:worker-wages:starter')
                ->where('balance_tg', '!=', 0)->exists()) {
            throw new RuntimeException('Cannot roll back recorded worker wages.');
        }
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->dropColumn(['wage_tg', 'wage_rules_version']);
        });
        Schema::table('production_workers', function (Blueprint $table): void {
            $table->dropColumn('wages_earned_tg');
        });
        DB::table('tg_accounts')->where('account_key', 'system:worker-wages:starter')->delete();
    }
};
