<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StarterPlotLease
{
    public function __construct(private readonly TerraGoldLedger $ledger) {}

    public function grant(User $user): void
    {
        $territoryId = DB::table('territories')->where('code', 'starter')->value('id');
        $plotId = DB::table('plots')->insertGetId([
            'territory_id' => $territoryId,
            'grid_x' => ((int) $user->id - 1) % 1000,
            'grid_y' => intdiv((int) $user->id - 1, 1000),
            'terrain' => 'farmland',
        ]);
        $now = now('UTC');
        DB::table('plot_leases')->insert([
            'plot_id' => $plotId,
            'owner_user_id' => $user->id,
            'starts_at' => $now,
            'free_rent_until' => $now->copy()->addDays((int) config('game.starter_lease_free_days')),
            'rent_paid_until' => $now->copy()->addDays((int) config('game.starter_lease_free_days')),
            'status' => 'active',
        ]);
    }

    /** @return array{costTG: int, days: int, graceDays: int, maxPrepaidDays: int, rulesVersion: string} */
    public function rentTerms(): array
    {
        $cost = config('game.starter_rent_cost_tg');
        $days = config('game.starter_rent_days');
        $grace = config('game.starter_rent_grace_days');
        $maxPrepaid = config('game.starter_rent_max_prepaid_days');
        $version = config('game.starter_rent_rules_version');
        if (! is_int($cost) || $cost < 1 || $cost > 1_000_000
            || ! is_int($days) || $days < 1 || $days > 365
            || ! is_int($grace) || $grace < 0 || $grace > 30
            || ! is_int($maxPrepaid) || $maxPrepaid < $days || $maxPrepaid > 365
            || ! is_string($version) || $version === '') {
            throw new RuntimeException('Invalid starter rent rules.');
        }

        return ['costTG' => $cost, 'days' => $days, 'graceDays' => $grace,
            'maxPrepaidDays' => $maxPrepaid, 'rulesVersion' => $version];
    }

    /** @return array<string, mixed>|null */
    public function forPlayer(User $user): ?array
    {
        $lease = DB::table('plot_leases as leases')->join('plots', 'plots.id', '=', 'leases.plot_id')
            ->join('territories', 'territories.id', '=', 'plots.territory_id')
            ->where('leases.owner_user_id', $user->id)->where('leases.status', 'active')
            ->where('territories.code', 'starter')->where('plots.terrain', 'farmland')
            ->orderBy('leases.id')->first([
                'leases.id', 'territories.code', 'plots.grid_x', 'plots.grid_y',
                'plots.terrain', 'leases.starts_at', 'leases.free_rent_until', 'leases.rent_paid_until',
            ]);
        if ($lease === null) {
            return null;
        }

        $terms = $this->rentTerms();
        $paidUntil = Carbon::parse($lease->rent_paid_until, 'UTC')->utc();
        $now = now('UTC');
        $standing = $now->lte($paidUntil) ? 'paid'
            : ($now->lte($paidUntil->copy()->addDays($terms['graceDays'])) ? 'grace' : 'paused');
        $renewalStart = $now->gt($paidUntil) ? $now : $paidUntil;

        return [
            'leaseId' => (int) $lease->id,
            'territory' => $lease->code,
            'x' => (int) $lease->grid_x,
            'y' => (int) $lease->grid_y,
            'terrain' => $lease->terrain,
            'startsAtUtc' => $lease->starts_at,
            'freeRentUntilUtc' => $lease->free_rent_until,
            'rentPaidUntilUtc' => $lease->rent_paid_until,
            'rentStanding' => $standing,
            'rentTerms' => $terms,
            'canRenew' => $renewalStart->copy()->addDays($terms['days'])
                ->lte($now->copy()->addDays($terms['maxPrepaidDays'])),
        ];
    }

    public function renew(User $user, string $requestKey): object
    {
        if (! preg_match('/^[A-Za-z0-9_-]{8,80}$/', $requestKey)) {
            throw new RuntimeException('Invalid lease renewal request.');
        }
        $terms = $this->rentTerms();

        try {
            return DB::transaction(function () use ($user, $requestKey, $terms): object {
                $existing = $this->replayedRenewal($user, $requestKey);
                if ($existing !== null) {
                    return $existing;
                }
                $lease = DB::table('plot_leases as lease')
                    ->join('plots as plot', 'plot.id', '=', 'lease.plot_id')
                    ->join('territories as territory', 'territory.id', '=', 'plot.territory_id')
                    ->where('lease.owner_user_id', $user->id)
                    ->where('lease.status', 'active')->where('lease.starts_at', '<=', now('UTC'))
                    ->where('territory.code', 'starter')->where('plot.terrain', 'farmland')
                    ->orderBy('lease.id')->lockForUpdate()->first(['lease.*']);
                if ($lease === null) {
                    throw new RuntimeException('Active starter lease not found.');
                }
                $existing = $this->replayedRenewal($user, $requestKey, true);
                if ($existing !== null) {
                    return $existing;
                }
                if ($lease->rent_paid_until === null) {
                    throw new RuntimeException('Lease rent state is missing.');
                }
                $now = now('UTC');
                $paidUntil = Carbon::parse($lease->rent_paid_until, 'UTC')->utc();
                $periodStart = $now->gt($paidUntil) ? $now : $paidUntil;
                $nextPaidUntil = $periodStart->copy()->addDays($terms['days']);
                if ($nextPaidUntil->gt($now->copy()->addDays($terms['maxPrepaidDays']))) {
                    throw new RuntimeException('Lease is already paid too far ahead.');
                }
                $playerAccount = DB::table('tg_accounts')
                    ->where('account_key', 'player:'.$user->id.':starter')->first();
                $rentAccount = DB::table('tg_accounts')
                    ->where('account_key', 'system:land-rent:starter')->first();
                if ($playerAccount === null || $rentAccount === null) {
                    throw new RuntimeException('Lease rent accounts are missing.');
                }
                $transactionId = $this->ledger->post('lease:renewal:'.$lease->id.':'.$requestKey,
                    'starter-land-rent', [
                        $playerAccount->id => -$terms['costTG'],
                        $rentAccount->id => $terms['costTG'],
                    ], $terms['rulesVersion']);
                $updated = DB::table('plot_leases')->where('id', $lease->id)
                    ->where('status', 'active')->where('rent_paid_until', $lease->rent_paid_until)
                    ->update(['rent_paid_until' => $nextPaidUntil]);
                if ($updated !== 1) {
                    throw new RuntimeException('Lease changed during renewal.');
                }
                $renewalId = DB::table('plot_lease_renewals')->insertGetId([
                    'lease_id' => $lease->id,
                    'owner_user_id' => $user->id,
                    'request_key' => $requestKey,
                    'amount_tg' => $terms['costTG'],
                    'period_start' => $periodStart,
                    'paid_until' => $nextPaidUntil,
                    'rules_version' => $terms['rulesVersion'],
                    'transaction_id' => $transactionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return DB::table('plot_lease_renewals')->where('id', $renewalId)->first();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->replayedRenewal($user, $requestKey);
            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    private function replayedRenewal(User $user, string $requestKey, bool $lock = false): ?object
    {
        $query = DB::table('plot_lease_renewals')->where('owner_user_id', $user->id)
            ->where('request_key', $requestKey);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }
}
