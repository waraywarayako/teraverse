<?php

use App\Economy\MarketService;
use App\Economy\NpcSupplyService;
use App\Economy\StarterPlotLease;
use App\Economy\StarterToolMaintenance;
use App\Economy\WheatProductionService;
use App\Economy\WheatSeedRestock;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$script, $userId, $requestKey, $unitPriceTG, $quantity, $gatePath, $readyPath, $operation] = $argv;
file_put_contents($readyPath, 'ready');
$deadline = microtime(true) + 15;
while (! file_exists($gatePath)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, 'Market worker gate timed out.');
        exit(2);
    }
    usleep(10_000);
}

try {
    $user = User::findOrFail((int) $userId);
    if ($operation === 'production-complete') {
        $job = app(WheatProductionService::class)->complete($user, (int) $unitPriceTG);
        echo json_encode(['id' => $job->id, 'status' => $job->status]);
    } elseif ($operation === 'production-start-seed') {
        try {
            $job = app(WheatProductionService::class)->start($user, (int) $unitPriceTG, $requestKey);
            echo json_encode(['id' => $job->id, 'status' => 'started']);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'NPC wheat seed stock is exhausted.') {
                throw $exception;
            }
            echo json_encode(['id' => 0, 'status' => 'seed-exhausted']);
        }
    } elseif ($operation === 'production-start') {
        try {
            $job = app(WheatProductionService::class)->start($user, (int) $unitPriceTG, $requestKey);
            echo json_encode(['id' => $job->id, 'status' => 'started']);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Worker is already busy.') {
                throw $exception;
            }
            echo json_encode(['id' => 0, 'status' => 'busy']);
        }
    } elseif ($operation === 'tool-repair') {
        $repair = app(StarterToolMaintenance::class)->repair($user, (int) $unitPriceTG, $requestKey);
        echo json_encode(['id' => $repair->id, 'status' => 'repaired']);
    } elseif ($operation === 'seed-restock') {
        $event = app(WheatSeedRestock::class)->restock((int) $quantity, $requestKey, 'Local stock transfer');
        echo json_encode(['id' => $event->id, 'status' => 'restocked']);
    } elseif ($operation === 'lease-renew') {
        $renewal = app(StarterPlotLease::class)->renew($user, $requestKey);
        echo json_encode(['id' => $renewal->id, 'status' => 'renewed']);
    } elseif ($operation === 'market-cancel') {
        $cancelled = app(MarketService::class)->cancel($user, (int) $unitPriceTG);
        echo json_encode(['id' => (int) $unitPriceTG, 'status' => $cancelled ? 'cancelled' : 'already-settled']);
    } elseif ($operation === 'market-sell') {
        $order = app(MarketService::class)->place(
            $user, 'sell', 'wheat', (int) $unitPriceTG, (int) $quantity, $requestKey
        );
        echo json_encode(['id' => $order->id, 'status' => $order->status]);
    } elseif ($operation === 'market-buy-capacity') {
        try {
            $order = app(MarketService::class)->place(
                $user, 'buy', 'wheat', (int) $unitPriceTG, (int) $quantity, $requestKey
            );
            echo json_encode(['id' => $order->id, 'status' => $order->status]);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Wheat inventory capacity exceeded.') {
                throw $exception;
            }
            echo json_encode(['id' => 0, 'status' => 'capacity-rejected']);
        }
    } elseif ($operation === 'market-buy-velocity') {
        try {
            $order = app(MarketService::class)->place(
                $user, 'buy', 'wheat', (int) $unitPriceTG, (int) $quantity, $requestKey
            );
            echo json_encode(['id' => $order->id, 'status' => $order->status]);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Market order velocity limit exceeded.') {
                throw $exception;
            }
            echo json_encode(['id' => 0, 'status' => 'velocity-rejected']);
        }
    } elseif ($operation === 'npc-purchase') {
        $purchase = app(NpcSupplyService::class)->purchaseWheat($user, (int) $quantity, $requestKey);
        echo json_encode(['id' => $purchase->id, 'status' => 'purchased']);
    } else {
        $order = app(MarketService::class)->place(
            $user, 'buy', 'wheat', (int) $unitPriceTG, (int) $quantity, $requestKey
        );
        echo json_encode(['id' => $order->id, 'status' => $order->status]);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage());
    exit(1);
}
