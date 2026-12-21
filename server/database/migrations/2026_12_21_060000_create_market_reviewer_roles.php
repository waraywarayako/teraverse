<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
        });
        Schema::create('user_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->string('grant_reason', 120);
            $table->timestamps();
            $table->unique(['user_id', 'role_id']);
        });
        Schema::create('role_assignment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('role_code', 64);
            $table->string('action', 16);
            $table->string('reason', 120);
            $table->timestamps();
        });
        Schema::create('market_review_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained('market_review_cases')->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 16);
            $table->string('evidence_hash', 64);
            $table->string('reason', 120);
            $table->timestamps();
            $table->unique(['case_id', 'evidence_hash', 'action']);
        });
        DB::table('roles')->insert(['code' => 'market_reviewer']);
    }

    public function down(): void
    {
        if (DB::table('user_roles')->exists() || DB::table('role_assignment_events')->exists()
            || DB::table('market_review_decisions')->exists()) {
            throw new RuntimeException('Cannot roll back recorded market reviewer actions.');
        }
        Schema::dropIfExists('market_review_decisions');
        Schema::dropIfExists('role_assignment_events');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('roles');
    }
};
