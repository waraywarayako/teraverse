<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->timestamp('next_attempt_at')->nullable();
            $table->index(['status', 'next_attempt_at', 'ready_at'], 'production_jobs_due_retry_index');
        });
    }

    public function down(): void
    {
        if (DB::table('production_jobs')->whereNotNull('next_attempt_at')->exists()) {
            throw new RuntimeException('Cannot discard scheduled production retries.');
        }
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->dropIndex('production_jobs_due_retry_index');
            $table->dropColumn('next_attempt_at');
        });
    }
};
