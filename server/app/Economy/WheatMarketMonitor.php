<?php

namespace App\Economy;

use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WheatMarketMonitor
{
    /** @return array{product: string, periodDays: int, minimumFillsPerEdge: int, rings: list<array<string, int>>} */
    public function rings(int $periodDays, int $limit): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new RuntimeException('Wheat ring report limit must be 1 to 100.');
        }
        $edges = $this->fills($periodDays)
            ->whereColumn('sell.owner_user_id', '<>', 'buy.owner_user_id')
            ->selectRaw('sell.owner_user_id as seller_user_id, buy.owner_user_id as buyer_user_id, '
                .'COUNT(*) as fill_count, SUM(fill.quantity) as volume, MAX(fill.id) as last_fill_id')
            ->groupBy('sell.owner_user_id', 'buy.owner_user_id')
            ->havingRaw('COUNT(*) >= 2');
        $sql = 'WITH edges AS ('.$edges->toSql().') '
            .'SELECT e1.seller_user_id AS first_user_id, e2.seller_user_id AS second_user_id, '
            .'e3.seller_user_id AS third_user_id, '
            .'e1.fill_count AS first_edge_fills, e2.fill_count AS second_edge_fills, '
            .'e3.fill_count AS third_edge_fills, '
            .'e1.volume AS first_edge_volume, e2.volume AS second_edge_volume, '
            .'e3.volume AS third_edge_volume, '
            .'e1.last_fill_id AS first_edge_last_fill_id, '
            .'e2.last_fill_id AS second_edge_last_fill_id, '
            .'e3.last_fill_id AS third_edge_last_fill_id '
            .'FROM edges e1 '
            .'JOIN edges e2 ON e1.buyer_user_id = e2.seller_user_id '
            .'JOIN edges e3 ON e2.buyer_user_id = e3.seller_user_id '
            .'AND e3.buyer_user_id = e1.seller_user_id '
            .'WHERE e1.seller_user_id < e2.seller_user_id '
            .'AND e1.seller_user_id < e3.seller_user_id '
            .'ORDER BY (e1.volume + e2.volume + e3.volume) DESC, '
            .'e1.seller_user_id, e2.seller_user_id, e3.seller_user_id LIMIT ?';
        $rows = DB::select($sql, [...$edges->getBindings(), $limit]);

        return [
            'product' => 'wheat',
            'periodDays' => $periodDays,
            'minimumFillsPerEdge' => 2,
            'rings' => array_map(fn (object $ring): array => [
                'firstUserId' => (int) $ring->first_user_id,
                'secondUserId' => (int) $ring->second_user_id,
                'thirdUserId' => (int) $ring->third_user_id,
                'firstEdgeFills' => (int) $ring->first_edge_fills,
                'secondEdgeFills' => (int) $ring->second_edge_fills,
                'thirdEdgeFills' => (int) $ring->third_edge_fills,
                'firstEdgeVolume' => (int) $ring->first_edge_volume,
                'secondEdgeVolume' => (int) $ring->second_edge_volume,
                'thirdEdgeVolume' => (int) $ring->third_edge_volume,
                'firstEdgeLastFillId' => (int) $ring->first_edge_last_fill_id,
                'secondEdgeLastFillId' => (int) $ring->second_edge_last_fill_id,
                'thirdEdgeLastFillId' => (int) $ring->third_edge_last_fill_id,
            ], $rows),
        ];
    }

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
