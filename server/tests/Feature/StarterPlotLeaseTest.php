<?php

namespace Tests\Feature;

use App\Economy\TerraGoldLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class StarterPlotLeaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_allocates_distinct_owner_scoped_farmland_without_a_tg_charge(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 10:00:00 UTC'));
        config()->set('game.starter_lease_free_days', 3);
        $this->getJson('/api/land/starter')->assertUnauthorized();

        $first = $this->register('first-plot@example.com');
        $second = $this->register('second-plot@example.com');
        $this->assertDatabaseCount('plots', 2);
        $this->assertDatabaseCount('plot_leases', 2);

        Auth::forgetGuards();
        $firstPlot = $this->withToken($first['token'])->getJson('/api/land/starter')->assertOk()
            ->assertJsonPath('starterPlot.territory', 'starter')
            ->assertJsonPath('starterPlot.terrain', 'farmland')
            ->assertJsonPath('starterPlot.x', ($first['id'] - 1) % 1000)
            ->assertJsonPath('starterPlot.y', intdiv($first['id'] - 1, 1000))
            ->assertJsonPath('starterPlot.freeRentUntilUtc', '2026-12-25 10:00:00')
            ->json('starterPlot');
        Auth::forgetGuards();
        $secondPlot = $this->withToken($second['token'])->getJson('/api/land/starter')->assertOk()
            ->assertJsonPath('starterPlot.x', ($second['id'] - 1) % 1000)
            ->assertJsonPath('starterPlot.y', intdiv($second['id'] - 1, 1000))
            ->json('starterPlot');
        $this->assertNotSame($firstPlot['leaseId'], $secondPlot['leaseId']);
        $this->assertDatabaseCount('tg_transactions', 2);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    /** @return array{id: int, token: string} */
    private function register(string $email): array
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Plot player', 'email' => $email,
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
        ])->assertCreated();

        return ['id' => $response->json('user.id'), 'token' => $response->json('token')];
    }
}
