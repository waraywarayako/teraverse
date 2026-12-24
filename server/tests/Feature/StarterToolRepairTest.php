<?php

namespace Tests\Feature;

use App\Economy\StarterPlotLease;
use App\Economy\StarterToolMaintenance;
use App\Economy\TerraGoldLedger;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class StarterToolRepairTest extends TestCase
{
    use RefreshDatabase;

    public function test_worn_hoe_pauses_new_jobs_until_prepaid_repair(): void
    {
        config(['game.starter_tool_durability_uses' => 2]);
        [$farmer, $workerId, $toolId] = $this->farmer();
        $token = $farmer->createToken('test', ['game:read', 'game:play'])->plainTextToken;
        $this->finishJob($farmer, $workerId, 'wear-job-0001');
        $this->finishJob($farmer, $workerId, 'wear-job-0002');
        $this->assertSame(99_900, app(TerraGoldLedger::class)->starterBalance($farmer));

        $this->withToken($token)->getJson('/api/production/state')->assertOk()
            ->assertJsonPath('toolTerms.durabilityUses', 2)
            ->assertJsonPath('equipment.0.state', 'worn')->assertJsonPath('equipment.0.remainingUses', 0)
            ->assertJsonPath('equipment.0.upkeepFundTG', 4)->assertJsonPath('equipment.0.canRepair', true)
            ->assertJsonPath('equipment.1.state', 'usable')->assertJsonPath('equipment.1.canRepair', false);
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'wear-job-0003',
        ])->assertStatus(409)->assertJsonPath('message', 'Hand hoe is worn out; repair it to start a job.');
        $this->assertDatabaseCount('production_jobs', 2);
        $this->assertSame(99_900, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'wear-job-0002',
        ])->assertOk()->assertJsonPath('job.status', 'completed');

        $url = '/api/production/equipment/'.$toolId.'/repair';
        $first = $this->withToken($token)->postJson($url, ['requestKey' => 'repair-key-0001'])->assertOk()
            ->assertJsonPath('repair.wearUses', 2)->assertJsonPath('repair.upkeepSpentTG', 4)
            ->assertJsonPath('repair.playerChargeTG', 0)->assertJsonPath('repair.rulesVersion', 'starter-tool-1');
        $this->withToken($token)->postJson($url, ['requestKey' => 'repair-key-0001'])->assertOk()
            ->assertJsonPath('repair.id', $first->json('repair.id'));
        $this->withToken($token)->postJson($url, ['requestKey' => 'repair-key-0002'])->assertStatus(409)
            ->assertJsonPath('message', 'Hand hoe does not need repair.');

        $this->assertDatabaseCount('equipment_repairs', 1);
        $this->assertSame(0, $this->balance('system:wheat-tool-upkeep:starter'));
        $this->assertSame(4, $this->balance('system:wheat-tool-repair:starter'));
        $this->assertSame(99_900, app(TerraGoldLedger::class)->starterBalance($farmer));
        Artisan::call('market:calibrate-wheat', ['--days' => 1]);
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['toolMaintenance'];
        $this->assertSame([1, 2, 4, 0, true], [$report['repairs'], $report['repairedUses'],
            $report['upkeepSpentTG'], $report['wornOutTools'], $report['reconciles']]);

        $this->finishJob($farmer, $workerId, 'wear-job-0004');
        $this->assertDatabaseHas('player_equipment', [
            'id' => $toolId, 'use_count' => 3, 'wear_uses' => 1, 'upkeep_fund_tg' => 2,
        ]);
        $this->assertSame(99_850, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_repair_is_owner_scoped_and_rejects_tools_in_use(): void
    {
        [$farmer, $workerId, $toolId] = $this->farmer();
        [$other] = $this->farmer();
        $url = '/api/production/equipment/'.$toolId.'/repair';
        $this->postJson($url, ['requestKey' => 'repair-key-0001'])->assertUnauthorized();
        $job = app(WheatProductionService::class)->start($farmer, $workerId, 'in-use-job-0001');

        $readOnly = $farmer->createToken('read', ['game:read'])->plainTextToken;
        $this->withToken($readOnly)->postJson($url, ['requestKey' => 'repair-key-0001'])->assertForbidden();
        Auth::forgetGuards();
        $token = $farmer->createToken('play', ['game:read', 'game:play'])->plainTextToken;
        $this->withToken($token)->postJson($url, ['requestKey' => 'repair-key-0001', 'costTG' => 0])->assertStatus(422);
        $this->withToken($token)->postJson($url, ['requestKey' => 'repair-key-0001'])->assertStatus(409)
            ->assertJsonPath('message', 'Hand hoe is in use; wait for the wheat job to finish.');

        $this->travel(10)->minutes();
        app(WheatProductionService::class)->complete($farmer, (int) $job->id);
        Auth::forgetGuards();
        $otherToken = $other->createToken('play', ['game:read', 'game:play'])->plainTextToken;
        $this->withToken($otherToken)->postJson($url, ['requestKey' => 'repair-key-0001'])->assertNotFound();
        DB::table('player_equipment')->where('id', $toolId)->update(['state' => 'broken']);
        try {
            app(StarterToolMaintenance::class)->repair($farmer, $toolId, 'repair-key-0001');
            $this->fail('A non-usable tool must not be repaired by wear maintenance.');
        } catch (RuntimeException $exception) {
            $this->assertSame('This hand hoe cannot be repaired.', $exception->getMessage());
        }
        $this->assertDatabaseCount('equipment_repairs', 0);
        $this->assertSame(2, $this->balance('system:wheat-tool-upkeep:starter'));
    }

    public function test_repair_key_cannot_move_between_tools_and_zero_upkeep_needs_no_posting(): void
    {
        config(['game.wheat_tool_upkeep_cost_tg' => 0]);
        [$farmer, $workerId, $toolId] = $this->farmer();
        $this->finishJob($farmer, $workerId, 'zero-upkeep-job-1');
        $repair = app(StarterToolMaintenance::class)->repair($farmer, $toolId, 'zero-repair-0001');
        $this->assertSame(0, (int) $repair->upkeep_spent_tg);
        $this->assertNull($repair->transaction_id);
        $otherTool = (int) DB::table('player_equipment')->where('owner_user_id', $farmer->id)
            ->where('starter_slot', 2)->value('id');
        $this->expectExceptionMessage('Repair request key was reused with a different tool.');
        app(StarterToolMaintenance::class)->repair($farmer, $otherTool, 'zero-repair-0001');
    }

    public function test_browser_player_can_repair_with_csrf_session_form(): void
    {
        config(['game.starter_tool_durability_uses' => 1]);
        [$farmer, $workerId, $toolId] = $this->farmer();
        $this->post('/play/production/equipment/'.$toolId.'/repair', ['requestKey' => 'web-repair-0001'])
            ->assertUnauthorized();
        $this->assertDatabaseCount('equipment_repairs', 0);
        $this->finishJob($farmer, $workerId, 'web-wear-job-1');

        $this->actingAs($farmer, 'web')->get('/play')->assertOk()->assertSee('hand hoe: worn')
            ->assertSee('0 of 1 jobs left before repair')->assertSee('2 TG upkeep set aside')
            ->assertSee('Repair hand hoe (no extra charge)');
        foreach ([1, 2] as $attempt) {
            $this->post('/play/production/equipment/'.$toolId.'/repair', ['requestKey' => 'web-repair-0001'])
                ->assertRedirect('/play')->assertSessionHasNoErrors();
        }
        $this->get('/play')->assertOk()->assertSee('1 of 1 jobs left before repair')
            ->assertDontSee('Repair hand hoe (');
        $this->assertDatabaseCount('equipment_repairs', 1);
        $this->assertSame(99_950, app(TerraGoldLedger::class)->starterBalance($farmer));
    }

    public function test_migration_backfills_wear_only_from_jobs_that_paid_upkeep(): void
    {
        [$farmer, $workerId, $toolId] = $this->farmer();
        $legacy = $this->finishJob($farmer, $workerId, 'backfill-job-001');
        $this->finishJob($farmer, $workerId, 'backfill-job-002');
        Artisan::call('migrate:rollback', ['--step' => 1, '--force' => true]);
        DB::table('production_jobs')->where('id', $legacy->id)->update([
            'tool_upkeep_cost_tg' => null, 'labor_cost_tg' => null, 'expense_rules_version' => null,
        ]);
        Artisan::call('migrate', ['--force' => true]);
        $this->assertDatabaseHas('player_equipment', [
            'id' => $toolId, 'use_count' => 2, 'wear_uses' => 1, 'upkeep_fund_tg' => 2,
        ]);
    }

    /** @return array{User, int, int} */
    private function farmer(): array
    {
        $farmer = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($farmer);
        app(WheatProductionService::class)->grantStarterWorkers($farmer);
        app(StarterPlotLease::class)->grant($farmer);

        return [$farmer,
            (int) DB::table('production_workers')->where('owner_user_id', $farmer->id)->where('starter_slot', 1)->value('id'),
            (int) DB::table('player_equipment')->where('owner_user_id', $farmer->id)->where('starter_slot', 1)->value('id')];
    }

    private function finishJob(User $farmer, int $workerId, string $requestKey): object
    {
        $job = app(WheatProductionService::class)->start($farmer, $workerId, $requestKey);
        $this->travel(10)->minutes();

        return app(WheatProductionService::class)->complete($farmer, (int) $job->id);
    }

    private function balance(string $accountKey): int
    {
        return (int) DB::table('tg_accounts')->where('account_key', $accountKey)->value('balance_tg');
    }
}
