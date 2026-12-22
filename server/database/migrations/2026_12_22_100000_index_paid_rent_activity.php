<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plot_lease_renewals', function (Blueprint $table): void {
            $table->index(['paid_until', 'period_start'], 'lease_renewals_paid_period_index');
        });
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->index(['plot_id', 'created_at'], 'production_jobs_plot_start_index');
        });
        if (Schema::hasIndex('production_jobs', 'production_jobs_plot_id_fallback_index')) {
            Schema::table('production_jobs', function (Blueprint $table): void {
                $table->dropIndex('production_jobs_plot_id_fallback_index');
            });
        }
    }

    public function down(): void
    {
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->index('plot_id', 'production_jobs_plot_id_fallback_index');
        });
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->dropIndex('production_jobs_plot_start_index');
        });
        Schema::table('plot_lease_renewals', function (Blueprint $table): void {
            $table->dropIndex('lease_renewals_paid_period_index');
        });
    }
};
