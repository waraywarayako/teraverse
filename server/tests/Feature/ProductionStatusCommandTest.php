<?php

namespace Tests\Feature;

use App\Economy\TerraGoldLedger;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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

        $player = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($player);
        $production = app(WheatProductionService::class);
        $production->grantStarterWorkers($player);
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
}
