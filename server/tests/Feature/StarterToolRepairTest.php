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
            ->assertJsonPath('repair.playerChargeTG', 0)->assertJsonPath('repair.rulesVersion', 'starter-tool-2');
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
        config(['game.wheat_labor_cost_tg' => 0]);
        $legacy = $this->finishJob($farmer, $workerId, 'backfill-job-001');
        $this->finishJob($farmer, $workerId, 'backfill-job-002');
        Artisan::call('migrate:rollback', ['--step' => 3, '--force' => true]);
        DB::table('production_jobs')->where('id', $legacy->id)->update([
            'tool_upkeep_cost_tg' => null, 'labor_cost_tg' => null, 'expense_rules_version' => null,
        ]);
        Artisan::call('migrate', ['--force' => true]);
        $this->assertDatabaseHas('player_equipment', [
            'id' => $toolId, 'use_count' => 2, 'wear_uses' => 1, 'upkeep_fund_tg' => 2,
        ]);
    }

    public function test_player_can_let_a_job_start_repair_a_worn_hoe_from_prepaid_upkeep(): void
    {
        config(['game.starter_tool_durability_uses' => 2]);
        [$farmer, $workerId, $toolId] = $this->farmer();
        [$other] = $this->farmer();
        $token = $farmer->createToken('test', ['game:read', 'game:play'])->plainTextToken;
        $this->withToken($token)->getJson('/api/production/state')->assertJsonPath('toolSettings.autoRepair', false);
        $this->withToken($token)->putJson('/api/production/tool-settings', ['autoRepair' => true])
            ->assertOk()->assertJsonPath('toolSettings.autoRepair', true);
        $this->assertFalse(app(StarterToolMaintenance::class)->autoRepairEnabled($other));

        $this->finishJob($farmer, $workerId, 'auto-job-0001');
        $this->finishJob($farmer, $workerId, 'auto-job-0002');
        $this->assertDatabaseCount('equipment_repairs', 0);
        $body = ['workerId' => $workerId, 'requestKey' => 'auto-job-0003'];
        $first = $this->withToken($token)->postJson('/api/production/jobs', $body)->assertOk()
            ->assertJsonPath('job.costTG', 50)
            ->assertJsonPath('automaticRepair.wearUses', 2)->assertJsonPath('automaticRepair.upkeepSpentTG', 4)
            ->assertJsonPath('automaticRepair.playerChargeTG', 0)
            ->assertJsonPath('automaticRepair.rulesVersion', 'starter-tool-2');
        $this->withToken($token)->postJson('/api/production/jobs', $body)->assertOk()
            ->assertJsonPath('automaticRepair.id', $first->json('automaticRepair.id'));

        $this->assertDatabaseCount('equipment_repairs', 1);
        $this->assertDatabaseHas('equipment_repairs', ['production_job_id' => $first->json('job.id')]);
        $this->assertDatabaseHas('player_equipment', [
            'id' => $toolId, 'use_count' => 3, 'wear_uses' => 1, 'upkeep_fund_tg' => 2,
        ]);
        $this->assertSame(2, $this->balance('system:wheat-tool-upkeep:starter'));
        $this->assertSame(4, $this->balance('system:wheat-tool-repair:starter'));
        $this->assertSame(99_850, app(TerraGoldLedger::class)->starterBalance($farmer));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
        Artisan::call('market:calibrate-wheat', ['--days' => 1]);
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['toolMaintenance'];
        $this->assertSame([1, 1, true], [$report['repairs'], $report['automaticRepairs'], $report['reconciles']]);
    }

    public function test_failed_start_keeps_a_worn_hoe_and_its_upkeep_unchanged(): void
    {
        config(['game.starter_tool_durability_uses' => 1]);
        [$farmer, $workerId, $toolId] = $this->farmer();
        app(StarterToolMaintenance::class)->setAutoRepair($farmer, true);
        $this->finishJob($farmer, $workerId, 'poor-job-0001');
        DB::table('tg_accounts')->where('account_key', 'player:'.$farmer->id.':starter')->update(['balance_tg' => 49]);
        try {
            app(WheatProductionService::class)->start($farmer, $workerId, 'poor-job-0002');
            $this->fail('A job must not start without enough TG.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Insufficient Terra Gold balance.', $exception->getMessage());
        }
        $this->assertDatabaseCount('equipment_repairs', 0);
        $this->assertDatabaseCount('production_jobs', 1);
        $this->assertDatabaseHas('player_equipment', ['id' => $toolId, 'wear_uses' => 1, 'upkeep_fund_tg' => 2]);

        app(StarterToolMaintenance::class)->setAutoRepair($farmer, false);
        $this->expectExceptionMessage('Hand hoe is worn out; repair it to start a job.');
        app(WheatProductionService::class)->start($farmer, $workerId, 'poor-job-0003');
    }

    public function test_auto_repair_setting_needs_play_access_and_a_clear_choice(): void
    {
        [$farmer] = $this->farmer();
        $url = '/api/production/tool-settings';
        $this->putJson($url, ['autoRepair' => true])->assertUnauthorized();
        $readOnly = $farmer->createToken('read', ['game:read'])->plainTextToken;
        $this->withToken($readOnly)->putJson($url, ['autoRepair' => true])->assertForbidden();
        Auth::forgetGuards();
        $token = $farmer->createToken('play', ['game:read', 'game:play'])->plainTextToken;
        $this->withToken($token)->putJson($url, [])->assertStatus(422);
        $this->withToken($token)->putJson($url, ['autoRepair' => 'sometimes'])->assertStatus(422);
        $this->withToken($token)->putJson($url, ['autoRepair' => true, 'userId' => 1])->assertStatus(422);
        $this->assertFalse(app(StarterToolMaintenance::class)->autoRepairEnabled($farmer));
    }

    public function test_browser_player_can_switch_automatic_repair_on_and_off(): void
    {
        config(['game.starter_tool_durability_uses' => 1]);
        [$farmer, $workerId] = $this->farmer();
        $this->post('/play/production/auto-repair', ['autoRepair' => 1])->assertUnauthorized();
        $this->finishJob($farmer, $workerId, 'web-auto-job-1');
        DB::table('production_workers')->where('owner_user_id', $farmer->id)->where('starter_slot', 2)->delete();

        $this->actingAs($farmer, 'web')->get('/play')->assertSee('Turn automatic repair on')
            ->assertSee('hand hoe: worn')->assertDontSee('Start wheat job');
        $this->post('/play/production/auto-repair', ['autoRepair' => 1])->assertRedirect('/play');
        $this->get('/play')->assertSee('Turn automatic repair off')->assertSee('Start wheat job');
        $this->post('/play/production/jobs', ['workerId' => $workerId, 'requestKey' => 'web-auto-job-2'])
            ->assertRedirect('/play')->assertSessionHas('status', fn (string $status): bool => str_contains(
                $status, 'repaired automatically with 2 TG of upkeep'));
        $this->post('/play/production/auto-repair', ['autoRepair' => 0])->assertRedirect('/play');
        $this->assertFalse(app(StarterToolMaintenance::class)->autoRepairEnabled($farmer));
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
