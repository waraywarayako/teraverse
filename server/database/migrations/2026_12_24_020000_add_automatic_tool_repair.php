<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('auto_repair_tools')->default(false);
        });
        // A repair linked to a job was made automatically by that job's start.
        Schema::table('equipment_repairs', function (Blueprint $table): void {
            $table->foreignId('production_job_id')->nullable()->unique()
                ->constrained('production_jobs')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('equipment_repairs')->whereNotNull('production_job_id')->exists()) {
            throw new RuntimeException('Cannot roll back recorded automatic tool repairs.');
        }
        Schema::table('equipment_repairs', function (Blueprint $table): void {
            $table->dropForeign(['production_job_id']);
            $table->dropUnique(['production_job_id']);
            $table->dropColumn('production_job_id');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('auto_repair_tools');
        });
    }
};
