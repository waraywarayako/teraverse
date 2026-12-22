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
            $table->foreignId('plot_id')->nullable()->after('product_id')
                ->constrained('plots')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('production_jobs')->whereNotNull('plot_id')->exists()) {
            throw new RuntimeException('Cannot discard recorded production plot provenance.');
        }
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('plot_id');
        });
    }
};
