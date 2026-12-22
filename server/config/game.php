<?php

return [
    'rules_version' => 'starter-ledger-1',
    'starter_tg' => 100_000,
    'starter_issuance_cap_tg' => 10_000_000_000,
    'starter_lease_free_days' => 7,
    'market_rules_version' => 'market-3',
    'market_max_orders_per_hour' => 100,
    'wheat_market_min_unit_price_tg' => 1,
    'wheat_market_max_unit_price_tg' => 200,
    'wheat_market_max_order_quantity' => 1_000,
    'sale_tax_bps' => 200,
    'market_fee_bps' => 100,
    'wheat_production_rules_version' => 'wheat-production-1',
    'wheat_production_cost_tg' => 50,
    'wheat_production_output' => 100,
    'wheat_production_minutes' => 10,
    'wheat_inventory_capacity' => 1_000_000,
    'real_payments_enabled' => false,
    'real_withdrawals_enabled' => false,
];
