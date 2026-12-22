<?php

namespace Tests\Feature;

use App\Economy\StarterPlotLease;
use App\Economy\TerraGoldLedger;
use App\Economy\WheatProductionService;
use App\Economy\WheatSeedRestock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class WheatSeedRestockTest extends TestCase
{
    use RefreshDatabase;

    public function test_finite_reserve_restock_is_durable_replay_safe_and_reconciled_with_jobs(): void
    {
        $restock = app(WheatSeedRestock::class);
        $this->assertSame([
            'product' => 'wheat-seed',
            'reserveRemaining' => 1_000_000,
            'depotAvailable' => 100_000,
            'restockedUnits' => 0,
            'purchasedUnits' => 0,
            'consumedInJobs' => 0,
            'consumedOwnedSeeds' => 0,
            'ownedInventoryUnits' => 0,
            'reconciles' => true,
            'latestRestockId' => null,
        ], $restock->status());

        $first = $restock->restock(500, 'seed-restock-001', 'Local test replenishment');
        $this->assertSame($first->id,
            $restock->restock(500, 'seed-restock-001', 'Local test replenishment')->id);
        $this->assertDatabaseCount('seed_restock_events', 1);
        $this->assertDatabaseHas('seed_stock_reserves', ['remaining_quantity' => 999_500]);
        $this->assertSame(100_500, $restock->status()['depotAvailable']);

        $farmer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($farmer);
        $production = app(WheatProductionService::class);
        $production->grantStarterWorkers($farmer);
        app(StarterPlotLease::class)->grant($farmer);
        $workerId = DB::table('production_workers')->where('owner_user_id', $farmer->id)->value('id');
        $production->start($farmer, (int) $workerId, 'restock-seed-job-001');

        $status = $restock->status();
        $this->assertSame(999_500, $status['reserveRemaining']);
        $this->assertSame(100_499, $status['depotAvailable']);
        $this->assertSame(500, $status['restockedUnits']);
        $this->assertSame(1, $status['consumedInJobs']);
        $this->assertTrue($status['reconciles']);
        $this->assertSame((int) $first->id, $status['latestRestockId']);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_restock_enforces_exact_replay_finite_source_and_depot_cap(): void
    {
        $restock = app(WheatSeedRestock::class);
        $restock->restock(100, 'seed-restock-002', 'First local restock');
        try {
            $restock->restock(101, 'seed-restock-002', 'First local restock');
            $this->fail('Expected changed restock quantity to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Seed restock request key was reused with different terms.', $exception->getMessage());
        }
        try {
            $restock->restock(100, 'seed-restock-002', 'Changed local reason');
            $this->fail('Expected changed restock reason to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Seed restock request key was reused with different terms.', $exception->getMessage());
        }
        $this->assertDatabaseCount('seed_restock_events', 1);

        DB::table('seed_stock_reserves')->where('code', 'wheat-seed')->update(['remaining_quantity' => 2]);
        try {
            $restock->restock(3, 'seed-restock-003', 'Reserve exhausted test');
            $this->fail('Expected finite reserve exhaustion.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Wheat seed reserve is exhausted.', $exception->getMessage());
        }
        $this->assertDatabaseCount('seed_restock_events', 1);
        $this->assertFalse($restock->status()['reconciles']);

        DB::table('seed_stock_reserves')->where('code', 'wheat-seed')->update(['remaining_quantity' => 999_900]);
        $seedProductId = DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        DB::table('npc_supplies')->where('product_id', $seedProductId)
            ->update(['available_quantity' => 200_000]);
        try {
            $restock->restock(1, 'seed-restock-004', 'Depot cap test');
            $this->fail('Expected depot cap rejection.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Wheat seed depot capacity exceeded.', $exception->getMessage());
        }
        $this->assertDatabaseCount('seed_restock_events', 1);
        $this->assertDatabaseHas('seed_stock_reserves', ['remaining_quantity' => 999_900]);
    }

    public function test_local_command_validates_input_and_production_environment_is_denied(): void
    {
        $this->assertSame(1, Artisan::call('production:restock-seeds', [
            'quantity' => 'nope', 'requestKey' => 'seed-restock-005', '--reason' => 'Local restock reason',
        ]));
        $this->assertSame(1, Artisan::call('production:restock-seeds', [
            'quantity' => 1, 'requestKey' => 'seed-restock-005', '--reason' => 'short',
        ]));
        $this->assertDatabaseCount('seed_restock_events', 0);

        $this->assertSame(0, Artisan::call('production:restock-seeds', [
            'quantity' => 50, 'requestKey' => 'seed-restock-005', '--reason' => 'Local restock reason',
        ]));
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(50, $result['quantity']);
        $this->assertSame(999_950, $result['reserveRemaining']);
        $this->assertSame(100_050, $result['depotAvailable']);
        $this->assertSame(0, Artisan::call('production:seed-status'));
        $this->assertTrue(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['reconciles']);

        $previousEnvironment = app()->environment();
        $this->app->detectEnvironment(fn (): string => 'production');
        try {
            $this->assertSame(1, Artisan::call('production:restock-seeds', [
                'quantity' => 1, 'requestKey' => 'seed-restock-006', '--reason' => 'Denied production restock',
            ]));
        } finally {
            $this->app->detectEnvironment(fn (): string => $previousEnvironment);
        }
        $this->assertDatabaseCount('seed_restock_events', 1);
    }
}
