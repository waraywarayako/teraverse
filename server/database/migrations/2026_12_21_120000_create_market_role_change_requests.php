<?php

use App\Economy\MarketReviewerRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_role_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('target_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('proposer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('checker_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('request_key', 64);
            $table->string('role_code', 64);
            $table->string('action', 16);
            $table->string('reason', 120);
            $table->string('status', 16);
            $table->string('decision_reason', 120)->nullable();
            $table->boolean('changed')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['proposer_user_id', 'request_key']);
            $table->index(['status', 'id']);
        });
        Schema::table('role_assignment_events', function (Blueprint $table): void {
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('role_change_request_id')->nullable()
                ->constrained('market_role_change_requests')->restrictOnDelete();
        });
        DB::table('roles')->insert(['code' => MarketReviewerRoles::ROLE_ADMIN]);
    }

    public function down(): void
    {
        if (DB::table('market_role_change_requests')->exists()
            || DB::table('role_assignment_events')->whereNotNull('role_change_request_id')->exists()) {
            throw new RuntimeException('Cannot roll back recorded market role change requests.');
        }
        $roleId = DB::table('roles')->where('code', MarketReviewerRoles::ROLE_ADMIN)->value('id');
        if ($roleId !== null && (DB::table('user_roles')->where('role_id', $roleId)->exists()
            || DB::table('role_assignment_events')->where('role_code', MarketReviewerRoles::ROLE_ADMIN)->exists())) {
            throw new RuntimeException('Cannot roll back recorded market role administrators.');
        }
        Schema::table('role_assignment_events', function (Blueprint $table): void {
            $table->dropForeign(['actor_user_id']);
            $table->dropForeign(['role_change_request_id']);
            $table->dropColumn(['actor_user_id', 'role_change_request_id']);
        });
        Schema::dropIfExists('market_role_change_requests');
        DB::table('roles')->where('code', MarketReviewerRoles::ROLE_ADMIN)->delete();
    }
};
