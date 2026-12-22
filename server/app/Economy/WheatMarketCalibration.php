<?php

namespace App\Economy;

class WheatMarketCalibration
{
    public function __construct(
        private readonly WheatProductionService $production,
        private readonly WheatMarketRules $marketRules,
        private readonly NpcSupplyService $supply,
        private readonly WheatMarketHistory $history,
    ) {}

    /** @return array<string, mixed> */
    public function report(int $periodDays): array
    {
        $recipe = $this->production->recipe();
        $rules = $this->marketRules->describe();
        $depot = $this->supply->wheat();
        $history = $this->history->daily($periodDays);

        $fillCount = 0;
        $volume = 0;
        $grossTG = 0;
        $lowPrice = null;
        $highPrice = null;
        foreach ($history['days'] as $day) {
            $fillCount += $day['fillCount'];
            $volume += $day['volume'];
            $grossTG += $day['grossTG'];
            $lowPrice = $lowPrice === null ? $day['lowUnitPriceTG'] : min($lowPrice, $day['lowUnitPriceTG']);
            $highPrice = $highPrice === null ? $day['highUnitPriceTG'] : max($highPrice, $day['highUnitPriceTG']);
        }
        $weightedPrice = $volume > 0 ? intdiv($grossTG, $volume) : null;

        $references = [
            'marketMinimum' => $rules['minUnitPriceTG'],
            'depotPrice' => $depot['unitPriceTG'],
            'marketMaximum' => $rules['maxUnitPriceTG'],
        ];
        if ($weightedPrice !== null) {
            $references['observedWeighted'] = $weightedPrice;
        }

        $quotes = [];
        foreach ($references as $reference => $unitPriceTG) {
            $gross = $unitPriceTG * $recipe['outputQuantity'];
            $saleTax = intdiv($gross * $rules['saleTaxBps'] + 5000, 10_000);
            $marketFee = intdiv($gross * $rules['marketFeeBps'] + 5000, 10_000);
            $canSettle = $saleTax + $marketFee <= $gross;
            $net = $canSettle ? $gross - $saleTax - $marketFee : null;
            $quotes[] = [
                'reference' => $reference,
                'unitPriceTG' => $unitPriceTG,
                'withinMarketBand' => $unitPriceTG >= $rules['minUnitPriceTG']
                    && $unitPriceTG <= $rules['maxUnitPriceTG'],
                'settlementPossible' => $canSettle,
                'grossTG' => $gross,
                'saleTaxTG' => $saleTax,
                'marketFeeTG' => $marketFee,
                'sellerNetTG' => $net,
                'afterRecipeCostTG' => $net === null ? null : $net - $recipe['costTG'],
            ];
        }

        return [
            'product' => 'wheat',
            'periodDays' => $periodDays,
            'fromDate' => $history['fromDate'],
            'throughDate' => $history['throughDate'],
            'recipe' => $recipe,
            'marketRulesVersion' => $rules['rulesVersion'],
            'saleTaxBps' => $rules['saleTaxBps'],
            'marketFeeBps' => $rules['marketFeeBps'],
            'depot' => $depot,
            'seedDepot' => $this->supply->wheatSeeds(),
            'observedFills' => [
                'fillCount' => $fillCount,
                'volume' => $volume,
                'grossTG' => $grossTG,
                'lowUnitPriceTG' => $lowPrice,
                'highUnitPriceTG' => $highPrice,
                'weightedUnitPriceTG' => $weightedPrice,
            ],
            'batchQuotes' => $quotes,
        ];
    }
}
