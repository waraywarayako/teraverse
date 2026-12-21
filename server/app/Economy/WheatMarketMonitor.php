<?php

namespace App\Economy;

use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WheatMarketMonitor
{
    /** @return array{product: string, periodDays: int, totalFills: int, totalVolume: int, signalCount: int, signals: list<array{lowerUserId: int, higherUserId: int, fillCount: int, volume: int, twoWay: bool, reasons: list<string>}>} */
    public function report(int $periodDays): array
    {
        $totals = $this->fills($periodDays)
            ->selectRaw('COUNT(*) as fill_count, COALESCE(SUM(fill.quantity), 0) as volume')->first();
        $signals = [];
        $signalCount = 0;
        foreach ($this->signals($periodDays) as $signal) {
            $signalCount++;
            unset($signal['lastFillId']);
            $signals[] = $signal;
            usort($signals, fn (array $first, array $second): int => $second['volume'] <=> $first['volume']);
            if (count($signals) > 20) {
                array_pop($signals);
            }
        }

        return [
            'product' => 'wheat',
            'periodDays' => $periodDays,
            'totalFills' => (int) $totals->fill_count,
            'totalVolume' => (int) $totals->volume,
            'signalCount' => $signalCount,
            'signals' => $signals,
        ];
    }

    /** @return Generator<int, array{lowerUserId: int, higherUserId: int, fillCount: int, volume: int, lastFillId: int, twoWay: bool, reasons: list<string>}> */
    public function signals(int $periodDays): Generator
    {
        $lowerId = 'CASE WHEN buy.owner_user_id < sell.owner_user_id THEN buy.owner_user_id ELSE sell.owner_user_id END';
        $higherId = 'CASE WHEN buy.owner_user_id > sell.owner_user_id THEN buy.owner_user_id ELSE sell.owner_user_id END';
        $lowerBuyerFills = 'SUM(CASE WHEN buy.owner_user_id < sell.owner_user_id THEN 1 ELSE 0 END)';
        $pairs = $this->fills($periodDays)
            ->selectRaw($lowerId.' as lower_user_id, '.$higherId.' as higher_user_id, COUNT(*) as fill_count, SUM(fill.quantity) as volume, MAX(fill.id) as last_fill_id, '.$lowerBuyerFills.' as lower_buyer_fills')
            ->groupByRaw($lowerId.', '.$higherId)
            ->cursor();

        foreach ($pairs as $pair) {
            $reasons = [];
            $fillCount = (int) $pair->fill_count;
            $lowerBuyerCount = (int) $pair->lower_buyer_fills;
            $twoWay = $lowerBuyerCount > 0 && $lowerBuyerCount < $fillCount;
            if ($fillCount >= 3) {
                $reasons[] = 'repeated-pair';
            }
            if ($twoWay) {
                $reasons[] = 'two-way-flow';
            }
            if ($reasons !== []) {
                yield [
                    'lowerUserId' => (int) $pair->lower_user_id,
                    'higherUserId' => (int) $pair->higher_user_id,
                    'fillCount' => $fillCount,
                    'volume' => (int) $pair->volume,
                    'lastFillId' => (int) $pair->last_fill_id,
                    'twoWay' => $twoWay,
                    'reasons' => $reasons,
                ];
            }
        }
    }

    private function fills(int $periodDays): Builder
    {
        if ($periodDays < 1 || $periodDays > 30) {
            throw new RuntimeException('Wheat market monitoring period must be 1 to 30 days.');
        }

        $productId = DB::table('market_products')->where('code', 'wheat')->value('id');
        if ($productId === null) {
            throw new RuntimeException('Wheat market product is missing.');
        }
        $today = now('UTC')->startOfDay();

        return DB::table('market_fills as fill')
            ->join('market_orders as buy', 'buy.id', '=', 'fill.buy_order_id')
            ->join('market_orders as sell', 'sell.id', '=', 'fill.sell_order_id')
            ->where('fill.product_id', $productId)
            ->where('fill.created_at', '>=', $today->copy()->subDays($periodDays - 1))
            ->where('fill.created_at', '<', $today->copy()->addDay());
    }
}
