<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('player_equipment', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('starter_slot');
            $table->string('code', 32);
            $table->string('state', 16);
            $table->timestamps();
            $table->unique(['owner_user_id', 'starter_slot']);
        });

        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->foreignId('equipment_id')->nullable()->constrained('player_equipment')->restrictOnDelete();
        });

        $now = now();
        DB::table('production_workers')->orderBy('id')->chunkById(500, function ($workers) use ($now): void {
            $rows = [];
            foreach ($workers as $worker) {
                $rows[] = [
                    'owner_user_id' => $worker->owner_user_id,
                    'starter_slot' => $worker->starter_slot,
                    'code' => 'hand-hoe',
                    'state' => 'usable',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            if ($rows !== []) {
                DB::table('player_equipment')->insert($rows);
            }
        });
    }

    public function down(): void
    {
        if (DB::table('production_jobs')->whereNotNull('equipment_id')->exists()) {
            throw new RuntimeException('Cannot roll back recorded production equipment provenance.');
        }
        Schema::table('production_jobs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('equipment_id');
        });
        Schema::dropIfExists('player_equipment');
    }
};
