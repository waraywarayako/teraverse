<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_block_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained('market_review_cases')->restrictOnDelete();
            $table->string('evidence_hash', 64);
            $table->string('status', 16);
            $table->foreignId('proposer_user_id')->constrained('users')->restrictOnDelete();
            $table->string('proposal_reason', 120);
            $table->foreignId('checker_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reason', 120)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['case_id', 'evidence_hash']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('market_block_proposals')->exists()) {
            throw new RuntimeException('Cannot roll back recorded market block proposals.');
        }
        Schema::dropIfExists('market_block_proposals');
    }
};
