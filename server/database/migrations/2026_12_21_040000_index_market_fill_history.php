<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('market_fills', function (Blueprint $table): void {
            $table->index('created_at', 'market_fills_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('market_fills', function (Blueprint $table): void {
            $table->dropIndex('market_fills_created_idx');
        });
    }
};
