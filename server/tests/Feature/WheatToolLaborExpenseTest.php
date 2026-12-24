<?php

namespace Tests\Feature;

use App\Economy\NpcSupplyService;
use App\Economy\StarterPlotLease;
use App\Economy\TerraGoldLedger;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class WheatToolLaborExpenseTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_start_posts_versioned_tool_and_labor_expenses_once(): void
    {
        $token = $this->postJson('/api/auth/register', [
            'name' => 'Farmer', 'email' => 'expenses@example.com',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
        ])->assertCreated()->json('token');
        $farmer = User::where('email', 'expenses@example.com')->firstOrFail();

        Auth::forgetGuards();
        $state = $this->withToken($token)->getJson('/api/production/state')->assertOk()
            ->assertJsonPath('recipe.costTG', 50)
            ->assertJsonPath('recipe.ownedStartCostTG', 45)
            ->assertJsonPath('recipe.generalOperationsCostTG', 40)
            ->assertJsonPath('recipe.toolUpkeepCostTG', 2)
            ->assertJsonPath('recipe.laborCostTG', 3)
            ->assertJsonPath('recipe.expenseRulesVersion', 'wheat-expense-1')
            ->assertJsonPath('recipe.rulesVersion', 'wheat-production-4')
            ->assertJsonPath('equipment.0.useCount', 0);
        $workerId = $state->json('workers.0.id');

        foreach ([1, 2] as $attempt) {
            Auth::forgetGuards();
            $this->withToken($token)->postJson('/api/production/jobs', [
                'workerId' => $workerId, 'requestKey' => 'expense-job-0001',
            ])->assertOk()
                ->assertJsonPath('job.costTG', 50)
                ->assertJsonPath('job.toolUpkeepCostTG', 2)
                ->assertJsonPath('job.laborCostTG', 3)
                ->assertJsonPath('job.expenseRulesVersion', 'wheat-expense-1')
                ->assertJsonPath('job.rulesVersion', 'wheat-production-4');
        }

        $this->assertDatabaseCount('production_jobs', 1);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertSame(40, $this->balance('system:wheat-production:starter'));
        $this->assertSame(2, $this->balance('system:wheat-tool-upkeep:starter'));
        $this->assertSame(3, $this->balance('system:wheat-labor:starter'));
        $this->assertSame(5, $this->balance('system:npc-wheat-seed:starter'));
        $this->assertSame(1, DB::table('tg_transactions')->where('reason', 'wheat-production-cost')
            ->where('rules_version', 'wheat-production-4')->count());

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/production/state')->assertOk()
            ->assertJsonPath('equipment.0.useCount', 1)
            ->assertJsonPath('equipment.1.useCount', 0);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());

        $this->assertSame(0, Artisan::call('market:calibrate-wheat', ['--days' => 1]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([
            'jobsStarted' => 1, 'toolUpkeepTG' => 2, 'laborTG' => 3,
            'toolUpkeepMilliTGPerJob' => 2000, 'laborMilliTGPerJob' => 3000,
            'expenseRulesVersions' => ['wheat-expense-1'], 'starterToolUses' => 1, 'starterToolsUsed' => 1,
        ], $report['recordedJobExpenses']);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_owned_seed_job_splits_only_the_operations_charge(): void
    {
        $farmer = $this->farmer();
        app(NpcSupplyService::class)->purchaseWheatSeeds($farmer, 1, 'expense-seed-buy-1');
        $workerId = (int) DB::table('production_workers')->where('owner_user_id', $farmer->id)->value('id');

        $job = app(WheatProductionService::class)->start($farmer, $workerId, 'expense-owned-job-1');

        $this->assertSame('owned', $job->input_source);
        $this->assertSame(45, (int) $job->cost_tg);
        $this->assertSame(100_000 - 5 - 45, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertSame(40, $this->balance('system:wheat-production:starter'));
        $this->assertSame(2, $this->balance('system:wheat-tool-upkeep:starter'));
        $this->assertSame(3, $this->balance('system:wheat-labor:starter'));
        $this->assertSame(5, $this->balance('system:npc-wheat-seed:starter'));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_invalid_or_zero_expense_rules_are_explicit(): void
    {
        $farmer = $this->farmer();
        $workerId = (int) DB::table('production_workers')->where('owner_user_id', $farmer->id)->value('id');

        config(['game.wheat_tool_upkeep_cost_tg' => 40, 'game.wheat_labor_cost_tg' => 6]);
        try {
            app(WheatProductionService::class)->start($farmer, $workerId, 'expense-invalid-1');
            $this->fail('Expense rules above the operations charge must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Invalid wheat tool and labor expense rules.', $exception->getMessage());
        }
        $this->assertDatabaseCount('production_jobs', 0);
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertSame(0, (int) DB::table('player_equipment')->where('owner_user_id', $farmer->id)->sum('use_count'));

        config(['game.wheat_tool_upkeep_cost_tg' => 2, 'game.wheat_labor_cost_tg' => 0]);
        $job = app(WheatProductionService::class)->start($farmer, $workerId, 'expense-zero-labor-1');
        $this->assertSame(0, (int) $job->labor_cost_tg);
        $this->assertSame(43, $this->balance('system:wheat-production:starter'));
        $this->assertSame(2, $this->balance('system:wheat-tool-upkeep:starter'));
        $this->assertSame(0, $this->balance('system:wheat-labor:starter'));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_unusable_tool_rejection_records_no_use_or_expense(): void
    {
        $farmer = $this->farmer();
        $workerId = (int) DB::table('production_workers')->where('owner_user_id', $farmer->id)->value('id');
        DB::table('player_equipment')->where('owner_user_id', $farmer->id)->update(['state' => 'broken']);

        $this->expectExceptionMessage('A usable starter hand hoe is required for this worker.');
        try {
            app(WheatProductionService::class)->start($farmer, $workerId, 'expense-broken-1');
        } finally {
            $this->assertSame(0, (int) DB::table('player_equipment')->where('owner_user_id', $farmer->id)->sum('use_count'));
            $this->assertSame(0, $this->balance('system:wheat-tool-upkeep:starter'));
            $this->assertSame(0, $this->balance('system:wheat-labor:starter'));
        }
    }

    public function test_migration_backfills_measured_tool_use_from_legacy_jobs(): void
    {
        $farmer = $this->farmer();
        $workerId = (int) DB::table('production_workers')->where('owner_user_id', $farmer->id)->value('id');
        Artisan::call('migrate:rollback', ['--step' => 1, '--force' => true]);
        $equipmentId = (int) DB::table('player_equipment')->where('owner_user_id', $farmer->id)
            ->where('starter_slot', 1)->value('id');
        $productId = DB::table('market_products')->where('code', 'wheat')->value('id');
        foreach (['legacy-tool-job-1', 'legacy-tool-job-2'] as $requestKey) {
            DB::table('production_jobs')->insert([
                'owner_user_id' => $farmer->id, 'worker_id' => $workerId, 'product_id' => $productId,
                'equipment_id' => $equipmentId, 'recipe_key' => 'grow-wheat', 'request_key' => $requestKey,
                'output_quantity' => 100, 'cost_tg' => 50, 'rules_version' => 'wheat-production-3',
                'ready_at' => now(), 'status' => 'completed', 'completed_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Artisan::call('migrate', ['--force' => true]);

        $this->assertDatabaseHas('player_equipment', ['id' => $equipmentId, 'use_count' => 2]);
        $this->assertSame(2, DB::table('production_jobs')->whereNull('expense_rules_version')->count());
        $this->assertSame(0, $this->balance('system:wheat-tool-upkeep:starter'));
    }

    private function farmer(): User
    {
        $farmer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($farmer);
        app(WheatProductionService::class)->grantStarterWorkers($farmer);
        app(StarterPlotLease::class)->grant($farmer);

        return $farmer;
    }

    private function balance(string $accountKey): int
    {
        return (int) DB::table('tg_accounts')->where('account_key', $accountKey)->value('balance_tg');
    }
}
