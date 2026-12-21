<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarketTradeBlocks
{
    public function block(User $first, User $second, string $reason): void
    {
        if ((int) $first->id === (int) $second->id || ! preg_match('/^[A-Za-z0-9 _.-]{8,120}$/', $reason)) {
            throw new RuntimeException('Invalid market trade block.');
        }
        [$lowerId, $higherId] = [(int) min($first->id, $second->id), (int) max($first->id, $second->id)];
        DB::table('market_trade_blocks')->insertOrIgnore([
            'lower_user_id' => $lowerId,
            'higher_user_id' => $higherId,
            'reason' => $reason,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return list<int> */
    public function blockedCounterpartIds(int $userId): array
    {
        $lower = DB::table('market_trade_blocks')->where('lower_user_id', $userId)
            ->pluck('higher_user_id')->map(fn ($id): int => (int) $id)->all();
        $higher = DB::table('market_trade_blocks')->where('higher_user_id', $userId)
            ->pluck('lower_user_id')->map(fn ($id): int => (int) $id)->all();

        return [...$lower, ...$higher];
    }
}
