<?php

namespace App\Economy;

use RuntimeException;

class WheatMarketCalibration
{
    public function __construct(
        private readonly WheatProductionService $production,
        private readonly WheatMarketRules $marketRules,
        private readonly NpcSupplyService $supply,
        private readonly WheatMarketHistory $history,
        private readonly StarterPlotLease $leases,
    ) {}

    /** @return array<string, mixed> */
    public function report(int $periodDays, ?int $batchesPerRentTerm = null,
        ?int $toolCostTGPerBatch = null, ?int $laborCostTGPerBatch = null): array
    {
        if (($batchesPerRentTerm !== null && ($batchesPerRentTerm < 1 || $batchesPerRentTerm > 1_000_000))
            || ($toolCostTGPerBatch !== null && ($toolCostTGPerBatch < 0 || $toolCostTGPerBatch > 1_000_000))
            || ($laborCostTGPerBatch !== null && ($laborCostTGPerBatch < 0 || $laborCostTGPerBatch > 1_000_000))) {
            throw new RuntimeException('Invalid wheat calibration cost assumptions.');
        }
        $recipe = $this->production->recipe();
        $rules = $this->marketRules->describe();
        $depot = $this->supply->wheat();
        $history = $this->history->daily($periodDays);
        $rent = $this->leases->rentTerms();
        $rentMilliTGPerBatch = $batchesPerRentTerm === null ? null
            : intdiv($rent['costTG'] * 1000 + $batchesPerRentTerm - 1, $batchesPerRentTerm);
        $scenarioInputsProvided = $rentMilliTGPerBatch !== null
            && $toolCostTGPerBatch !== null && $laborCostTGPerBatch !== null;
        $scenarioCostMilliTG = $scenarioInputsProvided
            ? $recipe['costTG'] * 1000 + $rentMilliTGPerBatch
                + $toolCostTGPerBatch * 1000 + $laborCostTGPerBatch * 1000
            : null;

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
                'afterScenarioCostMilliTG' => $net === null || $scenarioCostMilliTG === null
                    ? null : $net * 1000 - $scenarioCostMilliTG,
            ];
        }

        return [
            'product' => 'wheat',
            'periodDays' => $periodDays,
            'fromDate' => $history['fromDate'],
            'throughDate' => $history['throughDate'],
            'recipe' => $recipe,
            'costScenario' => [
                'recipeChargeTG' => $recipe['costTG'],
                'seedCostTG' => $recipe['inputCostTG'],
                'operationsChargeTG' => $recipe['ownedStartCostTG'],
                'landRentTGPerTerm' => $rent['costTG'],
                'landRentDaysPerTerm' => $rent['days'],
                'batchesPerRentTerm' => $batchesPerRentTerm,
                'landRentMilliTGPerBatch' => $rentMilliTGPerBatch,
                'toolCostTGPerBatch' => $toolCostTGPerBatch,
                'laborCostTGPerBatch' => $laborCostTGPerBatch,
                'scenarioCostMilliTGPerBatch' => $scenarioCostMilliTG,
                'scenarioInputsProvided' => $scenarioInputsProvided,
                'stillUnpriced' => ['utilities', 'transport', 'storage', 'spoilage', 'unsold stock'],
            ],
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
