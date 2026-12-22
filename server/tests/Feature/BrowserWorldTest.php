<?php

namespace Tests\Feature;

use App\Economy\MarketReviewerRoles;
use App\Economy\PlayerRegistration;
use App\Economy\WheatProductionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BrowserWorldTest extends TestCase
{
    use RefreshDatabase;

    public function test_world_shows_owner_plot_and_worker_job_transitions_without_mutating_economy(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 10:00:00 UTC'));
        $this->getJson('/play/world')->assertUnauthorized();
        $registration = app(PlayerRegistration::class);
        $player = $registration->register('First player', 'world-first@example.com', 'a-long-test-password');
        $other = $registration->register('Second player', 'world-second@example.com', 'a-long-test-password');
        $this->actingAs($player, 'web');
        $this->get('/play')->assertOk()->assertSee('id="world-zoom"', false);

        $postings = DB::table('tg_postings')->count();
        $initial = $this->getJson('/play/world')->assertOk()
            ->assertJsonPath('plot.territory', 'starter')
            ->assertJsonPath('workers.0.activity', 'idle')
            ->assertJsonPath('workers.1.activity', 'idle');
        $this->assertStringContainsString('no-store', $initial->headers->get('Cache-Control'));
        $this->assertCount(2, $initial->json('tiles'));
        $this->assertCount(1, array_filter($initial->json('tiles'), fn (array $tile): bool => $tile['yours']));
        $this->assertStringNotContainsString($other->email, $initial->getContent());
        $this->assertStringNotContainsString('owner_user_id', $initial->getContent());
        $this->assertSame($postings, DB::table('tg_postings')->count());
        $x = $initial->json('plot.x');
        $y = $initial->json('plot.y');
        $this->assertSame($x, $initial->json('viewport.x'));
        $this->assertSame($y, $initial->json('viewport.y'));
        $panned = $this->getJson('/play/world?x='.($x + 1).'&y='.($y + 1))->assertOk()
            ->assertJsonPath('viewport.x', $x + 1)
            ->assertJsonPath('viewport.y', $y + 1);
        $this->assertLessThanOrEqual(15, count($panned->json('tiles')));
        $this->getJson('/play/world?x='.($x + 3).'&y='.$y)->assertUnprocessable();
        $this->getJson('/play/world?x=-1')->assertUnprocessable();
        $this->getJson('/play/world?owner=other')->assertUnprocessable();
        $this->assertSame($postings, DB::table('tg_postings')->count());

        $workerId = DB::table('production_workers')->where('owner_user_id', $player->id)
            ->orderBy('starter_slot')->value('id');
        $job = app(WheatProductionService::class)->start($player, (int) $workerId, 'world-job-0001');
        $this->getJson('/play/world')->assertOk()
            ->assertJsonPath('workers.0.state', 'busy')
            ->assertJsonPath('workers.0.activity', 'growing-wheat')
            ->assertJsonPath('workers.0.job.recipeKey', 'grow-wheat')
            ->assertJsonPath('workers.0.job.readyAtUtc', '2026-12-22T10:10:00+00:00');

        $this->travel(10)->minutes();
        $this->getJson('/play/world')->assertOk()->assertJsonPath('workers.0.activity', 'ready');
        DB::table('production_jobs')->where('id', $job->id)->update(['next_attempt_at' => now('UTC')->addMinutes(5)]);
        $this->getJson('/play/world')->assertOk()->assertJsonPath('workers.0.activity', 'waiting-for-space');
        app(WheatProductionService::class)->complete($player, (int) $job->id);
        $this->getJson('/play/world')->assertOk()
            ->assertJsonPath('workers.0.activity', 'carrying-wheat')
            ->assertJsonPath('workers.0.recentCompletedAtUtc', '2026-12-22T10:10:00+00:00')
            ->assertJsonPath('workers.0.job', null);
        $this->travel(6)->seconds();
        $this->getJson('/play/world')->assertOk()->assertJsonPath('workers.0.activity', 'idle');
        $this->assertDatabaseHas('player_inventory', ['owner_user_id' => $player->id, 'quantity' => 100]);
    }

    public function test_market_role_administrator_cannot_read_player_world(): void
    {
        $admin = app(PlayerRegistration::class)->register('Admin', 'world-admin@example.com', 'a-long-test-password');
        app(MarketReviewerRoles::class)->grant($admin, 'Local role test grant', MarketReviewerRoles::ROLE_ADMIN);
        $this->actingAs($admin, 'web');

        $this->getJson('/play/world')->assertForbidden();
    }
}
