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
            $table->string('input_source', 16)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('production_jobs')->whereNotNull('input_source')->exists()) {
            throw new RuntimeException('Cannot roll back recorded production input source.');
        }
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->dropColumn('input_source');
        });
    }
};
