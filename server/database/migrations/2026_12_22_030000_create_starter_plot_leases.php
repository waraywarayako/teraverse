<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('territories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->unsignedBigInteger('seed');
        });
        Schema::create('plots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('territory_id')->constrained('territories')->restrictOnDelete();
            $table->unsignedInteger('grid_x');
            $table->unsignedInteger('grid_y');
            $table->string('terrain', 24);
            $table->unique(['territory_id', 'grid_x', 'grid_y']);
        });
        Schema::create('plot_leases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plot_id')->unique()->constrained('plots')->restrictOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('free_rent_until');
            $table->string('status', 16);
            $table->index(['owner_user_id', 'status']);
        });

        $territoryId = DB::table('territories')->insertGetId(['code' => 'starter', 'seed' => 20261222]);
        DB::table('users')->orderBy('id')->chunkById(500, function ($users) use ($territoryId): void {
            $now = now('UTC');
            foreach ($users as $user) {
                $plotId = DB::table('plots')->insertGetId([
                    'territory_id' => $territoryId,
                    'grid_x' => ((int) $user->id - 1) % 1000,
                    'grid_y' => intdiv((int) $user->id - 1, 1000),
                    'terrain' => 'farmland',
                ]);
                DB::table('plot_leases')->insert([
                    'plot_id' => $plotId,
                    'owner_user_id' => $user->id,
                    'starts_at' => $now,
                    'free_rent_until' => $now->copy()->addDays(7),
                    'status' => 'active',
                ]);
            }
        });
    }

    public function down(): void
    {
        if (DB::table('plot_leases')->exists()) {
            throw new RuntimeException('Cannot roll back recorded starter plot leases.');
        }
        Schema::dropIfExists('plot_leases');
        Schema::dropIfExists('plots');
        Schema::dropIfExists('territories');
    }
};
