<?php

namespace App\Economy;

use RuntimeException;

class WheatInventoryCapacity
{
    public function limit(): int
    {
        $limit = config('game.wheat_inventory_capacity');
        if (! is_int($limit) || $limit < 1 || $limit > 1_000_000_000) {
            throw new RuntimeException('Invalid wheat inventory capacity rule.');
        }

        return $limit;
    }

    public function assertCanReceive(int $currentQuantity, int $incomingQuantity, int $buyReservedQuantity = 0): void
    {
        $limit = $this->limit();
        if ($currentQuantity < 0 || $incomingQuantity < 1 || $buyReservedQuantity < 0
            || $currentQuantity > $limit - $incomingQuantity - $buyReservedQuantity) {
            throw new RuntimeException('Wheat inventory capacity exceeded.');
        }
    }
}
