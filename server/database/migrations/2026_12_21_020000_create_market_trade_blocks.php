<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_trade_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lower_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('higher_user_id')->constrained('users')->restrictOnDelete();
            $table->string('reason', 120);
            $table->timestamps();
            $table->unique(['lower_user_id', 'higher_user_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('market_trade_blocks')->exists()) {
            throw new RuntimeException('Cannot roll back recorded market trade blocks.');
        }
        Schema::dropIfExists('market_trade_blocks');
    }
};
