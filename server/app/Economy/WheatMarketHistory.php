<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class WheatMarketHistory
{
    /** @return array{product: string, periodDays: int, fromDate: string, throughDate: string, days: list<array{date: string, fillCount: int, volume: int, grossTG: int, lowUnitPriceTG: int, highUnitPriceTG: int, volumeWeightedPriceTG: int}>} */
    public function daily(int $periodDays): array
    {
        if ($periodDays < 1 || $periodDays > 30) {
            throw new RuntimeException('Wheat market history period must be 1 to 30 days.');
        }

        $today = now('UTC')->startOfDay();
        $from = $today->copy()->subDays($periodDays - 1);
        $productId = DB::table('market_products')->where('code', 'wheat')->value('id');
        if ($productId === null) {
            throw new RuntimeException('Wheat market product is missing.');
        }

        $fills = DB::table('market_fills')
            ->where('product_id', $productId)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $today->copy()->addDay())
            ->selectRaw('DATE(created_at) as trade_date, COUNT(*) as fill_count, SUM(quantity) as volume, SUM(gross_tg) as gross_tg, MIN(unit_price_tg) as low_unit_price_tg, MAX(unit_price_tg) as high_unit_price_tg')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('trade_date')
            ->get();

        $days = [];
        foreach ($fills as $fill) {
            $volume = (int) $fill->volume;
            $days[] = [
                'date' => $fill->trade_date,
                'fillCount' => (int) $fill->fill_count,
                'volume' => $volume,
                'grossTG' => (int) $fill->gross_tg,
                'lowUnitPriceTG' => (int) $fill->low_unit_price_tg,
                'highUnitPriceTG' => (int) $fill->high_unit_price_tg,
                'volumeWeightedPriceTG' => intdiv((int) $fill->gross_tg, $volume),
            ];
        }

        return [
            'product' => 'wheat',
            'periodDays' => $periodDays,
            'fromDate' => $from->toDateString(),
            'throughDate' => $today->toDateString(),
            'days' => $days,
        ];
    }
}
