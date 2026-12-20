<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tg_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('account_key', 128)->unique();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('origin', 32);
            $table->bigInteger('balance_tg')->default(0);
            $table->timestamps();
        });

        Schema::create('tg_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('idempotency_key', 128)->unique();
            $table->string('reason', 128);
            $table->string('rules_version', 64);
            $table->timestamps();
        });

        Schema::create('tg_postings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transaction_id')->constrained('tg_transactions')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('tg_accounts')->restrictOnDelete();
            $table->bigInteger('delta_tg');
            $table->unique(['transaction_id', 'account_id']);
        });

        DB::table('tg_accounts')->insert([
            'account_key' => 'system:issuer',
            'owner_user_id' => null,
            'origin' => 'issuer',
            'balance_tg' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tg_postings');
        Schema::dropIfExists('tg_transactions');
        Schema::dropIfExists('tg_accounts');
    }
};
