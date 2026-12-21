<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_review_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lower_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('higher_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 16)->default('open');
            $table->unsignedBigInteger('last_fill_id')->default(0);
            $table->unsignedBigInteger('fill_count')->default(0);
            $table->unsignedBigInteger('volume')->default(0);
            $table->string('evidence_hash', 64)->default('');
            $table->json('reasons')->nullable();
            $table->timestamps();
            $table->unique(['lower_user_id', 'higher_user_id']);
        });

        Schema::create('market_review_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained('market_review_cases')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('evidence_hash', 64);
            $table->unsignedTinyInteger('period_days');
            $table->date('as_of_date');
            $table->unsignedBigInteger('last_fill_id');
            $table->unsignedBigInteger('fill_count');
            $table->unsignedBigInteger('volume');
            $table->json('reasons');
            $table->timestamps();
            $table->unique(['case_id', 'evidence_hash']);
        });
    }

    public function down(): void
    {
        if (DB::table('market_review_cases')->exists() || DB::table('market_review_events')->exists()) {
            throw new RuntimeException('Cannot roll back recorded market review evidence.');
        }
        Schema::dropIfExists('market_review_events');
        Schema::dropIfExists('market_review_cases');
    }
};
