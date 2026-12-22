<?php

namespace Tests\Feature;

use App\Economy\OfflineProductionReport;
use App\Economy\StarterPlotLease;
use App\Economy\TerraGoldLedger;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BrowserOfflineReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_completed_jobs_remain_visible_across_sessions_until_explicitly_acknowledged(): void
    {
        $player = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($player);
        $production = app(WheatProductionService::class);
        $production->grantStarterWorkers($player);
        app(StarterPlotLease::class)->grant($player);
        $workers = DB::table('production_workers')->where('owner_user_id', $player->id)
            ->orderBy('starter_slot')->pluck('id');
        $first = $production->start($player, (int) $workers[0], 'offline-first-0001');
        $second = $production->start($player, (int) $workers[1], 'offline-second-0001');
        DB::table('production_jobs')->whereIn('id', [$first->id, $second->id])
            ->update(['ready_at' => now('UTC')->subMinute()]);
        $production->complete($player, (int) $second->id);
        $production->complete($player, (int) $first->id);
        $postings = DB::table('tg_postings')->count();
        $this->actingAs($player, 'web');

        $this->get('/play')->assertOk()->assertSee('New production completions')
            ->assertSee('200 wheat completed');
        $this->post('/play/logout')->assertRedirect('/play');
        $this->post('/play/login', [
            'email' => $player->email, 'password' => 'password',
        ])->assertRedirect('/play');
        $this->get('/play')->assertOk()->assertSee('200 wheat completed');

        $report = app(OfflineProductionReport::class)->unseen($player, 1);
        $this->assertCount(1, $report['jobs']);
        $this->assertTrue($report['hasMore']);
        $this->assertSame(100, $report['totalOutputQuantity']);
        $this->post('/play/offline-report/acknowledge', [
            'jobIds' => [$second->id],
        ])->assertRedirect('/play');
        $this->get('/play')->assertOk()->assertSee('100 wheat completed');
        $this->post('/play/offline-report/acknowledge', [
            'jobIds' => [$second->id],
        ])->assertRedirect('/play');
        $this->assertDatabaseCount('production_report_acknowledgements', 1);
        $this->post('/play/offline-report/acknowledge', [
            'jobIds' => [$first->id],
        ])->assertRedirect('/play');
        $this->get('/play')->assertOk()->assertDontSee('New production completions');
        $this->assertDatabaseCount('production_report_acknowledgements', 2);
        $this->assertSame($postings, DB::table('tg_postings')->count());

        $later = $production->start($player, (int) $workers[0], 'offline-later-0001');
        DB::table('production_jobs')->where('id', $later->id)
            ->update(['ready_at' => now('UTC')->subMinute()]);
        $production->complete($player, (int) $later->id);
        $this->assertSame([$later->id], array_column(
            app(OfflineProductionReport::class)->unseen($player)['jobs'], 'id',
        ));
        $this->get('/play')->assertOk()->assertSee('100 wheat completed');
        $this->assertTrue($ledger->reconcile());
    }

    public function test_pending_and_other_players_jobs_cannot_be_acknowledged(): void
    {
        $player = User::factory()->create();
        $other = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        foreach ([$player, $other] as $user) {
            $ledger->issueStarter($user);
            app(WheatProductionService::class)->grantStarterWorkers($user);
            app(StarterPlotLease::class)->grant($user);
        }
        $production = app(WheatProductionService::class);
        $playerWorker = DB::table('production_workers')->where('owner_user_id', $player->id)->value('id');
        $otherWorker = DB::table('production_workers')->where('owner_user_id', $other->id)->value('id');
        $pending = $production->start($player, (int) $playerWorker, 'pending-report-0001');
        $completed = $production->start($other, (int) $otherWorker, 'other-report-0001');
        DB::table('production_jobs')->where('id', $completed->id)
            ->update(['ready_at' => now('UTC')->subMinute()]);
        $production->complete($other, (int) $completed->id);
        $this->actingAs($player, 'web');

        $this->get('/play')->assertOk()->assertDontSee('New production completions');
        foreach ([$pending->id, $completed->id] as $jobId) {
            $this->from('/play')->post('/play/offline-report/acknowledge', [
                'jobIds' => [$jobId],
            ])->assertRedirect('/play')->assertSessionHasErrors('action');
        }
        $this->post('/play/offline-report/acknowledge', [
            'jobIds' => [$pending->id, $pending->id],
        ])->assertSessionHasErrors('jobIds.0');
        $this->assertDatabaseCount('production_report_acknowledgements', 0);
        $this->assertTrue($ledger->reconcile());
    }
}
