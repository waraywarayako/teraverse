<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarketReviewerRoles
{
    public const REVIEWER = 'market_reviewer';

    public const APPEAL_DECIDER = 'market_appeal_decider';

    public const PROPOSAL_APPROVER = 'market_proposal_approver';

    public const ROLE_ADMIN = 'market_role_admin';

    public function has(User $user, string $roleCode = self::REVIEWER): bool
    {
        $this->validateRoleCode($roleCode);

        return DB::table('user_roles as assignment')
            ->join('roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.user_id', $user->id)
            ->where('role.code', $roleCode)->exists();
    }

    public function grant(User $user, string $reason, string $roleCode = self::REVIEWER,
        ?User $actor = null, ?int $requestId = null): bool
    {
        $this->validateReason($reason);
        $this->validateRoleCode($roleCode);
        $this->validateAuditContext($actor, $requestId);

        return DB::transaction(function () use ($user, $reason, $roleCode, $actor, $requestId): bool {
            $this->lockUser($user);
            $roleId = $this->roleId($roleCode);
            $now = now('UTC');
            $inserted = DB::table('user_roles')->insertOrIgnore([
                'user_id' => $user->id,
                'role_id' => $roleId,
                'grant_reason' => $reason,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($inserted === 1) {
                $this->record($user, $roleCode, 'granted', $reason, $actor, $requestId);
            }

            return $inserted === 1;
        }, attempts: 3);
    }

    public function revoke(User $user, string $reason, string $roleCode = self::REVIEWER,
        ?User $actor = null, ?int $requestId = null): bool
    {
        $this->validateReason($reason);
        $this->validateRoleCode($roleCode);
        $this->validateAuditContext($actor, $requestId);

        return DB::transaction(function () use ($user, $reason, $roleCode, $actor, $requestId): bool {
            $this->lockUser($user);
            $deleted = DB::table('user_roles')->where('user_id', $user->id)
                ->where('role_id', $this->roleId($roleCode))->delete();
            if ($deleted === 1) {
                $this->record($user, $roleCode, 'revoked', $reason, $actor, $requestId);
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

    private function roleId(string $roleCode): int
    {
        $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
        if ($roleId === null) {
            throw new RuntimeException('Market reviewer role is missing.');
        }

        return (int) $roleId;
    }

    private function validateRoleCode(string $roleCode): void
    {
        if (! in_array($roleCode, [self::REVIEWER, self::APPEAL_DECIDER,
            self::PROPOSAL_APPROVER, self::ROLE_ADMIN], true)) {
            throw new RuntimeException('Unsupported market reviewer role.');
        }
    }

    private function validateAuditContext(?User $actor, ?int $requestId): void
    {
        if (($actor === null) !== ($requestId === null) || ($requestId !== null && $requestId < 1)) {
            throw new RuntimeException('Invalid market role audit context.');
        }
    }

    private function validateReason(string $reason): void
    {
        if (! preg_match('/^[A-Za-z0-9 _.,-]{8,120}$/', $reason)) {
            throw new RuntimeException('Invalid market reviewer role reason.');
        }
    }

    private function record(User $user, string $roleCode, string $action, string $reason,
        ?User $actor, ?int $requestId): void
    {
        DB::table('role_assignment_events')->insert([
            'user_id' => $user->id,
            'role_code' => $roleCode,
            'action' => $action,
            'reason' => $reason,
            'actor_user_id' => $actor?->id,
            'role_change_request_id' => $requestId,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);
    }
}
