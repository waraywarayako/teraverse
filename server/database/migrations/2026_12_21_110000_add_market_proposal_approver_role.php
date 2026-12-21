<?php

use App\Economy\MarketReviewerRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->insert(['code' => MarketReviewerRoles::PROPOSAL_APPROVER]);
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('code', MarketReviewerRoles::PROPOSAL_APPROVER)->value('id');
        if ($roleId === null) {
            return;
        }
        if (DB::table('user_roles')->where('role_id', $roleId)->exists()
            || DB::table('role_assignment_events')->where('role_code', MarketReviewerRoles::PROPOSAL_APPROVER)->exists()) {
            throw new RuntimeException('Cannot roll back recorded market proposal approver roles.');
        }
        DB::table('roles')->where('id', $roleId)->delete();
    }
};
