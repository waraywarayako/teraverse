<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_review_appeals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proposal_id')->constrained('market_block_proposals')->restrictOnDelete();
            $table->foreignId('appellant_user_id')->constrained('users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->string('status', 16)->default('pending');
            $table->timestamps();
            $table->unique(['proposal_id', 'appellant_user_id']);
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        if (DB::table('market_review_appeals')->exists()) {
            throw new RuntimeException('Cannot roll back recorded market review appeals.');
        }
        Schema::dropIfExists('market_review_appeals');
    }
};
