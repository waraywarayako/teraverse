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

class ProductionStatusCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_reports_future_ready_retry_and_completed_jobs_without_mutating_them(): void
    {
        $this->assertSame(0, Artisan::call('production:status'));
        $empty = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('wheat', $empty['product']);
        $this->assertSame(0, $empty['pending']);
        $this->assertSame(0, $empty['ready']);
        $this->assertNull($empty['oldestReadyAt']);
        $this->assertNull($empty['lastDueRun']);
        $this->assertNull($empty['lastSuccessfulDueRunAtUtc']);

        $player = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($player);
        $production = app(WheatProductionService::class);
        $production->grantStarterWorkers($player);
        app(StarterPlotLease::class)->grant($player);
        $workerId = DB::table('production_workers')->where('owner_user_id', $player->id)->value('id');
        $job = $production->start($player, (int) $workerId, 'status-wheat-0001');
        $postings = DB::table('tg_postings')->count();

        $this->assertSame(0, Artisan::call('production:status'));
        $future = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([1, 0, 0, 1], [
            $future['pending'], $future['ready'], $future['waitingForRetry'], $future['future'],
        ]);

        DB::table('production_jobs')->where('id', $job->id)->update(['ready_at' => now('UTC')->subMinute()]);
        $this->assertSame(0, Artisan::call('production:status'));
        $ready = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([1, 1, 0, 0], [
            $ready['pending'], $ready['ready'], $ready['waitingForRetry'], $ready['future'],
        ]);
        $this->assertNotNull($ready['oldestReadyAt']);

        DB::table('production_jobs')->where('id', $job->id)
            ->update(['next_attempt_at' => now('UTC')->addMinutes(5)]);
        $this->assertSame(0, Artisan::call('production:status'));
        $waiting = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([1, 0, 1, 0], [
            $waiting['pending'], $waiting['ready'], $waiting['waitingForRetry'], $waiting['future'],
        ]);
        $this->assertNull($waiting['oldestReadyAt']);
        $this->assertSame($postings, DB::table('tg_postings')->count());
        $this->assertDatabaseHas('production_jobs', ['id' => $job->id, 'status' => 'pending']);

        DB::table('production_jobs')->where('id', $job->id)->update(['next_attempt_at' => null]);
        $production->complete($player, (int) $job->id);
        $this->assertSame(0, Artisan::call('production:status'));
        $completed = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(0, $completed['pending']);
        $this->assertSame(1, $completed['completedLast24Hours']);
        $this->assertTrue($ledger->reconcile());
    }

    public function test_due_run_records_manual_success_and_status_remains_read_only(): void
    {
        DB::table('production_due_runs')->insert([
            'started_at' => now('UTC')->subDays(31),
            'finished_at' => now('UTC')->subDays(31),
            'status' => 'succeeded',
            'checked_jobs' => 0,
            'deferred_jobs' => 0,
        ]);
        $this->assertSame(0, Artisan::call('production:complete-due'));
        $this->assertDatabaseCount('production_due_runs', 1);

        $this->assertSame(0, Artisan::call('production:status'));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('succeeded', $report['lastDueRun']['status']);
        $this->assertSame(0, $report['lastDueRun']['checkedJobs']);
        $this->assertSame(0, $report['lastDueRun']['deferredJobs']);
        $this->assertNotNull($report['lastDueRun']['finishedAtUtc']);
        $this->assertSame($report['lastDueRun']['finishedAtUtc'], $report['lastSuccessfulDueRunAtUtc']);
        $this->assertDatabaseCount('production_due_runs', 1);
    }

    public function test_invalid_limit_is_not_recorded_and_failed_run_is_visible(): void
    {
        $this->assertSame(1, Artisan::call('production:complete-due', ['--limit' => '0']));
        $this->assertDatabaseCount('production_due_runs', 0);

        $production = \Mockery::mock(WheatProductionService::class);
        $production->shouldReceive('settleDueJobs')->once()->andThrow(new RuntimeException('Test settlement failure'));
        $this->app->instance(WheatProductionService::class, $production);

        try {
            Artisan::call('production:complete-due');
            $this->fail('Expected the settlement failure to be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Test settlement failure', $exception->getMessage());
        }

        $this->assertSame(0, Artisan::call('production:status'));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('failed', $report['lastDueRun']['status']);
        $this->assertNotNull($report['lastDueRun']['finishedAtUtc']);
        $this->assertNull($report['lastSuccessfulDueRunAtUtc']);
        $this->assertDatabaseCount('production_due_runs', 1);
    }
}
