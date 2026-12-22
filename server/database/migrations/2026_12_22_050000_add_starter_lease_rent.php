<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plot_leases', function (Blueprint $table): void {
            $table->timestamp('rent_paid_until')->nullable();
        });
        DB::table('plot_leases')->whereNull('rent_paid_until')
            ->update(['rent_paid_until' => DB::raw('free_rent_until')]);

        Schema::create('plot_lease_renewals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_id')->constrained('plot_leases')->restrictOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('request_key', 80);
            $table->unsignedBigInteger('amount_tg');
            $table->timestamp('period_start');
            $table->timestamp('paid_until');
            $table->string('rules_version', 64);
            $table->foreignId('transaction_id')->constrained('tg_transactions')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['owner_user_id', 'request_key']);
        });

        DB::table('tg_accounts')->insert([
            'account_key' => 'system:land-rent:starter',
            'owner_user_id' => null,
            'origin' => 'starter',
            'balance_tg' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (DB::table('plot_lease_renewals')->exists()) {
            throw new RuntimeException('Cannot roll back recorded lease rent payments.');
        }
        Schema::dropIfExists('plot_lease_renewals');
        Schema::table('plot_leases', function (Blueprint $table): void {
            $table->dropColumn('rent_paid_until');
        });
        DB::table('tg_accounts')->where('account_key', 'system:land-rent:starter')->delete();
    }
};
