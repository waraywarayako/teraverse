<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use OverflowException;
use RuntimeException;

class TerraGoldLedger
{
    public function issueStarter(User $user): bool
    {
        $amountTG = config('game.starter_tg');
        $capTG = config('game.starter_issuance_cap_tg');

        if (! is_int($amountTG) || $amountTG <= 0 || ! is_int($capTG) || $capTG < $amountTG) {
            throw new RuntimeException('Invalid starter issuance configuration.');
        }

        return DB::transaction(function () use ($user, $amountTG, $capTG): bool {
            $issuer = DB::table('tg_accounts')->where('account_key', 'system:issuer')->lockForUpdate()->first();

            if ($issuer === null) {
                throw new RuntimeException('Issuer account is missing.');
            }

            $accountKey = 'player:'.$user->id.':starter';
            DB::table('tg_accounts')->insertOrIgnore([
                'account_key' => $accountKey,
                'owner_user_id' => $user->id,
                'origin' => 'starter',
                'balance_tg' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $account = DB::table('tg_accounts')->where('account_key', $accountKey)->lockForUpdate()->first();

            if ($account === null || (int) $account->owner_user_id !== (int) $user->id || $account->origin !== 'starter') {
                throw new RuntimeException('Invalid starter account.');
            }

            $idempotencyKey = 'starter:user:'.$user->id;

            if (DB::table('tg_transactions')->where('idempotency_key', $idempotencyKey)->exists()) {
                return false;
            }

            $issuedTG = -((int) $issuer->balance_tg);

            if ($issuedTG < 0 || $issuedTG > $capTG - $amountTG) {
                throw new OverflowException('Starter issuance cap exhausted.');
            }

            $nextBalanceTG = (int) $account->balance_tg + $amountTG;

            if ($nextBalanceTG < 0 || $nextBalanceTG > $capTG) {
                throw new OverflowException('Starter account balance overflow.');
            }

            $transactionId = DB::table('tg_transactions')->insertGetId([
                'idempotency_key' => $idempotencyKey,
                'reason' => 'capped-starter-issuance',
                'rules_version' => config('game.rules_version'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('tg_postings')->insert([
                ['transaction_id' => $transactionId, 'account_id' => $issuer->id, 'delta_tg' => -$amountTG],
                ['transaction_id' => $transactionId, 'account_id' => $account->id, 'delta_tg' => $amountTG],
            ]);

            $issuerUpdated = DB::table('tg_accounts')->where('id', $issuer->id)
                ->where('balance_tg', $issuer->balance_tg)
                ->update(['balance_tg' => $issuer->balance_tg - $amountTG, 'updated_at' => now()]);
            $accountUpdated = DB::table('tg_accounts')->where('id', $account->id)
                ->where('balance_tg', $account->balance_tg)
                ->update(['balance_tg' => $nextBalanceTG, 'updated_at' => now()]);

            if ($issuerUpdated !== 1 || $accountUpdated !== 1) {
                throw new RuntimeException('Starter account changed during issuance.');
            }

            return true;
        }, attempts: 3);
    }

    public function starterBalance(User $user): int
    {
        return (int) (DB::table('tg_accounts')->where('account_key', 'player:'.$user->id.':starter')
            ->value('balance_tg') ?? 0);
    }

    public function reservedStarterBalance(User $user): int
    {
        return (int) (DB::table('tg_accounts')->where('account_key', 'player:'.$user->id.':starter:reserved')
            ->value('balance_tg') ?? 0);
    }

    /** @param array<int, int> $deltasByAccount */
    public function post(string $key, string $reason, array $deltasByAccount, ?string $rulesVersion = null): int
    {
        return DB::transaction(fn (): int => $this->postLocked($key, $reason, $deltasByAccount, $rulesVersion), attempts: 3);
    }

    /** @param array<int, int> $deltasByAccount */
    private function postLocked(string $key, string $reason, array $deltasByAccount, ?string $rulesVersion): int
    {
        if ($deltasByAccount === [] || array_sum($deltasByAccount) !== 0
            || count(array_filter($deltasByAccount, fn (int $delta): bool => $delta !== 0)) < 2) {
            throw new RuntimeException('Terra Gold posting is not balanced.');
        }

        $existing = DB::table('tg_transactions')->where('idempotency_key', $key)->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }

        $accounts = DB::table('tg_accounts')->whereIn('id', array_keys($deltasByAccount))
            ->orderBy('id')->lockForUpdate()->get();
        if ($accounts->count() !== count($deltasByAccount)) {
            throw new RuntimeException('Terra Gold account is missing.');
        }

        foreach ($accounts as $account) {
            $next = (int) $account->balance_tg + $deltasByAccount[$account->id];
            if (! is_int($next) || ($account->account_key !== 'system:issuer' && $next < 0)) {
                throw new RuntimeException('Insufficient Terra Gold balance.');
            }
        }

        $transactionId = DB::table('tg_transactions')->insertGetId([
            'idempotency_key' => $key,
            'reason' => $reason,
            'rules_version' => $rulesVersion ?? config('game.rules_version'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($accounts as $account) {
            $delta = $deltasByAccount[$account->id];
            if ($delta === 0) {
                continue;
            }
            DB::table('tg_postings')->insert([
                'transaction_id' => $transactionId,
                'account_id' => $account->id,
                'delta_tg' => $delta,
            ]);
            $updated = DB::table('tg_accounts')->where('id', $account->id)
                ->where('balance_tg', $account->balance_tg)
                ->update(['balance_tg' => (int) $account->balance_tg + $delta, 'updated_at' => now()]);
            if ($updated !== 1) {
                throw new RuntimeException('Terra Gold account changed during posting.');
            }
        }

        return $transactionId;
    }

    /** @return array{totalTG: int, starterTG: int, reservedTG: int, eligibleTG: int, entries: list<array{id: int, reason: string, rulesVersion: string, origin: string, accountKey: string, deltaTG: int, postedAt: string}>} */
    public function statement(User $user): array
    {
        $entries = DB::table('tg_postings as posting')
            ->join('tg_accounts as account', 'account.id', '=', 'posting.account_id')
            ->join('tg_transactions as transaction', 'transaction.id', '=', 'posting.transaction_id')
            ->where('account.owner_user_id', $user->id)
            ->orderBy('transaction.id')
            ->orderBy('posting.id')
            ->get([
                'transaction.id', 'transaction.reason', 'transaction.rules_version',
                'transaction.created_at', 'account.origin', 'account.account_key', 'posting.delta_tg',
            ])->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'reason' => $row->reason,
                'rulesVersion' => $row->rules_version,
                'origin' => $row->origin,
                'accountKey' => $row->account_key,
                'deltaTG' => (int) $row->delta_tg,
                'postedAt' => $row->created_at,
            ])->all();
        $starterTG = $this->starterBalance($user);
        $reservedTG = $this->reservedStarterBalance($user);

        return [
            'totalTG' => $starterTG + $reservedTG,
            'starterTG' => $starterTG,
            'reservedTG' => $reservedTG,
            'eligibleTG' => 0,
            'entries' => $entries,
        ];
    }

    /** @return list<array{reason: string, accountKey: string, deltaTG: int, postedAt: string}> */
    public function recentEntries(User $user, int $limit = 10): array
    {
        if ($limit < 1 || $limit > 50) {
            throw new RuntimeException('Wallet activity limit must be 1 to 50.');
        }

        return DB::table('tg_postings as posting')
            ->join('tg_accounts as account', 'account.id', '=', 'posting.account_id')
            ->join('tg_transactions as transaction', 'transaction.id', '=', 'posting.transaction_id')
            ->where('account.owner_user_id', $user->id)
            ->orderByDesc('posting.id')
            ->limit($limit)
            ->get(['transaction.reason', 'transaction.created_at', 'account.account_key', 'posting.delta_tg'])
            ->map(fn (object $row): array => [
                'reason' => $row->reason,
                'accountKey' => $row->account_key,
                'deltaTG' => (int) $row->delta_tg,
                'postedAt' => $row->created_at,
            ])->all();
    }

    public function reconcile(): bool
    {
        $accountTotal = (int) DB::table('tg_accounts')->sum('balance_tg');
        $unbalanced = DB::table('tg_postings')->select('transaction_id')->groupBy('transaction_id')
            ->havingRaw('SUM(delta_tg) <> 0')->exists();

        $negativeOrdinaryAccount = DB::table('tg_accounts')->where('account_key', '!=', 'system:issuer')
            ->where('balance_tg', '<', 0)->exists();

        if ($accountTotal !== 0 || $unbalanced || $negativeOrdinaryAccount) {
            throw new RuntimeException('Terra Gold ledger is not balanced.');
        }

        $postedByAccount = DB::table('tg_postings')->select('account_id')->selectRaw('SUM(delta_tg) AS total_tg')
            ->groupBy('account_id')->pluck('total_tg', 'account_id');

        foreach (DB::table('tg_accounts')->get(['id', 'balance_tg']) as $account) {
            if ((int) $account->balance_tg !== (int) ($postedByAccount[$account->id] ?? 0)) {
                throw new RuntimeException('Terra Gold account does not match its postings.');
            }
        }

        return true;
    }
}
