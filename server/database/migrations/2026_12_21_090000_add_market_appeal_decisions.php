<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('market_review_appeals', function (Blueprint $table): void {
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reason', 120)->nullable();
            $table->timestamp('decided_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('market_review_appeals')->whereNotNull('decided_at')->exists()) {
            throw new RuntimeException('Cannot roll back recorded market appeal decisions.');
        }
        Schema::table('market_review_appeals', function (Blueprint $table): void {
            $table->dropForeign(['reviewer_user_id']);
            $table->dropColumn(['reviewer_user_id', 'decision_reason', 'decided_at']);
        });
    }
};
