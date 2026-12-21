<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarketReviewerRoles
{
    public function has(User $user): bool
    {
        return DB::table('user_roles as assignment')
            ->join('roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.user_id', $user->id)
            ->where('role.code', 'market_reviewer')->exists();
    }

    public function grant(User $user, string $reason): bool
    {
        $this->validateReason($reason);

        return DB::transaction(function () use ($user, $reason): bool {
            $this->lockUser($user);
            $roleId = $this->roleId();
            $now = now('UTC');
            $inserted = DB::table('user_roles')->insertOrIgnore([
                'user_id' => $user->id,
                'role_id' => $roleId,
                'grant_reason' => $reason,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($inserted === 1) {
                $this->record($user, 'granted', $reason);
            }

            return $inserted === 1;
        }, attempts: 3);
    }

    public function revoke(User $user, string $reason): bool
    {
        $this->validateReason($reason);

        return DB::transaction(function () use ($user, $reason): bool {
            $this->lockUser($user);
            $deleted = DB::table('user_roles')->where('user_id', $user->id)
                ->where('role_id', $this->roleId())->delete();
            if ($deleted === 1) {
                $this->record($user, 'revoked', $reason);
            }

            return $deleted === 1;
        }, attempts: 3);
    }

    private function lockUser(User $user): void
    {
        if (DB::table('users')->where('id', $user->id)->lockForUpdate()->first() === null) {
            throw new RuntimeException('Market reviewer user is missing.');
        }
    }

    private function roleId(): int
    {
        $roleId = DB::table('roles')->where('code', 'market_reviewer')->value('id');
        if ($roleId === null) {
            throw new RuntimeException('Market reviewer role is missing.');
        }

        return (int) $roleId;
    }

    private function validateReason(string $reason): void
    {
        if (! preg_match('/^[A-Za-z0-9 _.,-]{8,120}$/', $reason)) {
            throw new RuntimeException('Invalid market reviewer role reason.');
        }
    }

    private function record(User $user, string $action, string $reason): void
    {
        DB::table('role_assignment_events')->insert([
            'user_id' => $user->id,
            'role_code' => 'market_reviewer',
            'action' => $action,
            'reason' => $reason,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);
    }
}
