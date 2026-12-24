<?php

namespace Tests\Feature;

use App\Economy\StarterPlotLease;
use App\Economy\TerraGoldLedger;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class WorkerWageTest extends TestCase
{
    use RefreshDatabase;

    public function test_finished_job_credits_its_labor_share_to_its_worker_once(): void
    {
        [$farmer, $workerId] = $this->farmer();
        $token = $farmer->createToken('test', ['game:read', 'game:play'])->plainTextToken;
        $jobId = $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'wage-job-0001',
        ])->assertOk()->assertJsonPath('job.costTG', 50)->assertJsonPath('job.wageTG', null)->json('job.id');
        $this->withToken($token)->postJson('/api/production/jobs/'.$jobId.'/complete')->assertStatus(409);
        $this->assertSame([3, 0], $this->laborAndWages());

        config(['game.wheat_labor_cost_tg' => 7]);
        $this->travel(10)->minutes();
        foreach ([1, 2] as $attempt) {
            $this->withToken($token)->postJson('/api/production/jobs/'.$jobId.'/complete')->assertOk()
                ->assertJsonPath('job.wageTG', 3)->assertJsonPath('job.wageRulesVersion', 'worker-wage-1');
        }

        $this->assertSame([0, 3], $this->laborAndWages());
        $this->assertSame(1, DB::table('tg_transactions')->where('reason', 'worker-wage')->count());
        $this->withToken($token)->getJson('/api/production/state')->assertOk()
            ->assertJsonPath('workers.0.wagesEarnedTG', 3)->assertJsonPath('workers.1.wagesEarnedTG', 0);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
        Artisan::call('market:calibrate-wheat', ['--days' => 1]);
        $this->assertSame([
            'rulesVersion' => 'worker-wage-1', 'jobsPaid' => 1, 'wagesTG' => 3,
            'wagesEarnedByWorkersTG' => 3, 'wagesAccountTG' => 3, 'reconciles' => true,
        ], json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['workerWages']);
    }

    public function test_scheduled_completion_pays_only_when_the_wheat_fits(): void
    {
        [$farmer, $workerId] = $this->farmer();
        app(WheatProductionService::class)->start($farmer, $workerId, 'wage-due-0001');
        $this->travel(10)->minutes();
        config(['game.wheat_inventory_capacity' => 99]);
        $this->assertSame(['checked' => 1, 'deferredForCapacity' => 1],
            app(WheatProductionService::class)->settleDueJobs(10));
        $this->assertSame([3, 0], $this->laborAndWages());

        config(['game.wheat_inventory_capacity' => 1_000]);
        $this->travel(5)->minutes();
        app(WheatProductionService::class)->settleDueJobs(10);
        app(WheatProductionService::class)->settleDueJobs(10);
        $this->assertSame([0, 3], $this->laborAndWages());
        $this->assertDatabaseHas('production_workers', ['id' => $workerId, 'state' => 'idle', 'wages_earned_tg' => 3]);
    }

    public function test_jobs_without_a_recorded_labor_share_finish_without_a_wage(): void
    {
        [$farmer, $workerId] = $this->farmer();
        $production = app(WheatProductionService::class);
        config(['game.wheat_labor_cost_tg' => 0]);
        $zero = $production->start($farmer, $workerId, 'wage-zero-0001');
        $this->travel(10)->minutes();
        $this->assertSame(0, (int) $production->complete($farmer, (int) $zero->id)->wage_tg);

        $legacy = $production->start($farmer, $workerId, 'wage-legacy-001');
        DB::table('production_jobs')->where('id', $legacy->id)->update([
            'tool_upkeep_cost_tg' => null, 'labor_cost_tg' => null, 'expense_rules_version' => null,
        ]);
        $this->travel(10)->minutes();
        $done = $production->complete($farmer, (int) $legacy->id);
        $this->assertSame('completed', $done->status);
        $this->assertNull($done->wage_tg);
        $this->assertNull($done->wage_rules_version);
        $this->assertSame(0, DB::table('tg_transactions')->where('reason', 'worker-wage')->count());
        $this->assertDatabaseHas('production_workers', ['id' => $workerId, 'wages_earned_tg' => 0]);
    }

    public function test_browser_shows_wages_earned_and_migration_keeps_paid_wages(): void
    {
        [$farmer, $workerId] = $this->farmer();
        $job = app(WheatProductionService::class)->start($farmer, $workerId, 'wage-web-0001');
        $this->actingAs($farmer, 'web')->get('/play')->assertOk()->assertSee('wages earned: 0 TG')
            ->assertDontSee('wages earned: 3 TG');
        $this->travel(10)->minutes();
        $this->post('/play/production/jobs/'.$job->id.'/complete')->assertRedirect('/play')
            ->assertSessionHas('status', 'Completed wheat job #'.$job->id.'. Its worker earned 3 TG.');
        $this->get('/play')->assertOk()->assertSee('wages earned: 3 TG')->assertSee('99,950');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot roll back recorded worker wages.');
        (require database_path('migrations/2026_12_24_030000_add_worker_wages.php'))->down();
    }

    /** @return array{User, int} */
    private function farmer(): array
    {
        $farmer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($farmer);
        app(WheatProductionService::class)->grantStarterWorkers($farmer);
        app(StarterPlotLease::class)->grant($farmer);

        return [$farmer, (int) DB::table('production_workers')->where('owner_user_id', $farmer->id)
            ->where('starter_slot', 1)->value('id')];
    }

    /** @return array{int, int} */
    private function laborAndWages(): array
    {
        $balances = DB::table('tg_accounts')->pluck('balance_tg', 'account_key');

        return [(int) $balances['system:wheat-labor:starter'], (int) $balances['system:worker-wages:starter']];
    }
}
