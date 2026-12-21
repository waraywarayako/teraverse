<?php

namespace App\Economy;

use RuntimeException;

class WheatMarketRules
{
    public function __construct(private readonly WheatInventoryCapacity $capacity) {}

    /** @return array{product: string, rulesVersion: string, minUnitPriceTG: int, maxUnitPriceTG: int, maxOrderQuantity: int, maxOrdersPerHour: int, saleTaxBps: int, marketFeeBps: int, inventoryCapacity: int} */
    public function describe(): array
    {
        $version = config('game.market_rules_version');
        $minimum = config('game.wheat_market_min_unit_price_tg');
        $maximum = config('game.wheat_market_max_unit_price_tg');
        $quantity = config('game.wheat_market_max_order_quantity');
        $hourly = config('game.market_max_orders_per_hour');
        $saleTax = config('game.sale_tax_bps');
        $fee = config('game.market_fee_bps');
        if (! is_string($version) || $version === ''
            || ! is_int($minimum) || $minimum < 1
            || ! is_int($maximum) || $maximum < $minimum || $maximum > 1_000_000
            || ! is_int($quantity) || $quantity < 1 || $quantity > 1_000_000
            || ! is_int($hourly) || $hourly < 1 || $hourly > 10_000
            || ! is_int($saleTax) || $saleTax < 0
            || ! is_int($fee) || $fee < 0 || $saleTax + $fee > 10_000) {
            throw new RuntimeException('Invalid wheat market rules.');
        }

        return [
            'product' => 'wheat',
            'rulesVersion' => $version,
            'minUnitPriceTG' => $minimum,
            'maxUnitPriceTG' => $maximum,
            'maxOrderQuantity' => $quantity,
            'maxOrdersPerHour' => $hourly,
            'saleTaxBps' => $saleTax,
            'marketFeeBps' => $fee,
            'inventoryCapacity' => $this->capacity->limit(),
        ];
    }

    /** @return array{product: string, rulesVersion: string, minUnitPriceTG: int, maxUnitPriceTG: int, maxOrderQuantity: int, maxOrdersPerHour: int, saleTaxBps: int, marketFeeBps: int, inventoryCapacity: int} */
    public function validateNewOrder(string $productCode, int $unitPriceTG, int $quantity): array
    {
        $rules = $this->describe();
        if ($productCode !== $rules['product'] || $unitPriceTG < $rules['minUnitPriceTG']
            || $unitPriceTG > $rules['maxUnitPriceTG'] || $quantity < 1
            || $quantity > $rules['maxOrderQuantity']) {
            throw new RuntimeException('Order is outside published wheat market limits.');
        }

        return $rules;
    }
}
