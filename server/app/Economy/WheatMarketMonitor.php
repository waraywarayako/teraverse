<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class WheatMarketMonitor
{
    /** @return array{product: string, periodDays: int, totalFills: int, totalVolume: int, signalCount: int, signals: list<array{lowerUserId: int, higherUserId: int, fillCount: int, volume: int, twoWay: bool, reasons: list<string>}>} */
    public function report(int $periodDays): array
    {
        if ($periodDays < 1 || $periodDays > 30) {
            throw new RuntimeException('Wheat market monitoring period must be 1 to 30 days.');
        }

        $productId = DB::table('market_products')->where('code', 'wheat')->value('id');
        if ($productId === null) {
            throw new RuntimeException('Wheat market product is missing.');
        }
        $today = now('UTC')->startOfDay();
        $fills = DB::table('market_fills as fill')
            ->join('market_orders as buy', 'buy.id', '=', 'fill.buy_order_id')
            ->join('market_orders as sell', 'sell.id', '=', 'fill.sell_order_id')
            ->where('fill.product_id', $productId)
            ->where('fill.created_at', '>=', $today->copy()->subDays($periodDays - 1))
            ->where('fill.created_at', '<', $today->copy()->addDay());

        $totals = (clone $fills)->selectRaw('COUNT(*) as fill_count, COALESCE(SUM(fill.quantity), 0) as volume')->first();
        $lowerId = 'CASE WHEN buy.owner_user_id < sell.owner_user_id THEN buy.owner_user_id ELSE sell.owner_user_id END';
        $higherId = 'CASE WHEN buy.owner_user_id > sell.owner_user_id THEN buy.owner_user_id ELSE sell.owner_user_id END';
        $lowerBuyerFills = 'SUM(CASE WHEN buy.owner_user_id < sell.owner_user_id THEN 1 ELSE 0 END)';
        $pairs = $fills
            ->selectRaw($lowerId.' as lower_user_id, '.$higherId.' as higher_user_id, COUNT(*) as fill_count, SUM(fill.quantity) as volume, '.$lowerBuyerFills.' as lower_buyer_fills')
            ->groupByRaw($lowerId.', '.$higherId)
            ->cursor();

        $signals = [];
        $signalCount = 0;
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
                $signalCount++;
                $signals[] = [
                    'lowerUserId' => (int) $pair->lower_user_id,
                    'higherUserId' => (int) $pair->higher_user_id,
                    'fillCount' => $fillCount,
                    'volume' => (int) $pair->volume,
                    'twoWay' => $twoWay,
                    'reasons' => $reasons,
                ];
                usort($signals, fn (array $first, array $second): int => $second['volume'] <=> $first['volume']);
                if (count($signals) > 20) {
                    array_pop($signals);
                }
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
}
