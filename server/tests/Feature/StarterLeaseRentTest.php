<?php

namespace Tests\Feature;

use App\Economy\TerraGoldLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StarterLeaseRentTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_renewal_posts_virtual_rent_once_and_limits_prepayment(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 10:00:00 UTC'));
        $token = $this->register('rent-api@example.com');
        $user = User::where('email', 'rent-api@example.com')->firstOrFail();
        $postings = DB::table('tg_postings')->count();

        Auth::forgetGuards();
        $state = $this->withToken($token)->getJson('/api/land/starter')->assertOk()
            ->assertJsonPath('starterPlot.freeRentUntilUtc', '2026-12-29 10:00:00')
            ->assertJsonPath('starterPlot.rentPaidUntilUtc', '2026-12-29 10:00:00')
            ->assertJsonPath('starterPlot.rentStanding', 'paid')
            ->assertJsonPath('starterPlot.rentTerms.costTG', 100)
            ->assertJsonPath('starterPlot.canRenew', true);
        $this->assertStringContainsString('no-store', $state->headers->get('Cache-Control'));
        $this->assertSame($postings, DB::table('tg_postings')->count());

        $request = ['requestKey' => 'rent-api-0001'];
        Auth::forgetGuards();
        $first = $this->withToken($token)->postJson('/api/land/starter/renew', $request)->assertOk()
            ->assertJsonPath('renewal.costTG', 100)
            ->assertJsonPath('renewal.paidUntilUtc', '2027-01-05 10:00:00')
            ->assertJsonPath('starterPlot.canRenew', false);
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/land/starter/renew', $request)->assertOk()
            ->assertJsonPath('renewal.id', $first->json('renewal.id'));
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/land/starter/renew', [
            'requestKey' => 'rent-api-0002',
        ])->assertStatus(409)->assertJsonPath('message', 'Lease is already paid too far ahead.');
        DB::table('plot_leases')->where('owner_user_id', $user->id)->update(['status' => 'suspended']);
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/land/starter/renew', $request)->assertOk()
            ->assertJsonPath('renewal.id', $first->json('renewal.id'));
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/land/starter/renew', [
            'requestKey' => 'rent-api-0003',
        ])->assertStatus(409)->assertJsonPath('message', 'Active starter lease not found.');
        $this->assertDatabaseCount('plot_lease_renewals', 1);
        $this->assertSame(99_900, app(TerraGoldLedger::class)->starterBalance($user));
        $this->assertDatabaseHas('tg_accounts', [
            'account_key' => 'system:land-rent:starter', 'balance_tg' => 100,
        ]);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_overdue_lease_pauses_new_jobs_until_manual_browser_renewal(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 10:00:00 UTC'));
        $token = $this->register('rent-browser@example.com');
        $user = User::where('email', 'rent-browser@example.com')->firstOrFail();
        $workerId = DB::table('production_workers')->where('owner_user_id', $user->id)->value('id');
        $this->travel(10)->days();

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/land/starter')->assertOk()
            ->assertJsonPath('starterPlot.rentStanding', 'paused');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'paused-job-0001',
        ])->assertStatus(409)
            ->assertJsonPath('message', 'Farmland rent is overdue; renew the lease to start a job.');
        $this->assertDatabaseCount('production_jobs', 0);
        $this->assertSame(100_000, app(TerraGoldLedger::class)->starterBalance($user));

        $this->actingAs($user, 'web');
        $this->get('/play')->assertOk()->assertSee('Standing:')
            ->assertSee('paused')->assertSee('Renew land for 100 TG');
        $this->post('/play/land/starter/renew', [
            'requestKey' => 'rent-browser-0001',
        ])->assertRedirect('/play');
        $this->assertDatabaseHas('plot_lease_renewals', [
            'owner_user_id' => $user->id, 'amount_tg' => 100,
        ]);
        $this->assertSame(99_900, app(TerraGoldLedger::class)->starterBalance($user));
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/land/starter')->assertOk()
            ->assertJsonPath('starterPlot.rentStanding', 'paid');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/production/jobs', [
            'workerId' => $workerId, 'requestKey' => 'resumed-job-0001',
        ])->assertOk()->assertJsonPath('job.status', 'pending');
        $this->assertSame(99_850, app(TerraGoldLedger::class)->starterBalance($user));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    public function test_renewal_requires_play_access_and_enough_virtual_tg(): void
    {
        $this->postJson('/api/land/starter/renew', [
            'requestKey' => 'rent-guest-0001',
        ])->assertUnauthorized();
        config()->set('game.starter_tg', 50);
        $token = $this->register('rent-poor@example.com');
        $user = User::where('email', 'rent-poor@example.com')->firstOrFail();
        $readToken = $user->createToken('read-only-test', ['game:read'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($readToken)->postJson('/api/land/starter/renew', [
            'requestKey' => 'rent-read-0001',
        ])->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/land/starter/renew', [
            'requestKey' => 'rent-tamper-0001', 'costTG' => 1,
        ])->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/land/starter/renew', [
            'requestKey' => 'rent-poor-0001',
        ])->assertStatus(409)->assertJsonPath('message', 'Insufficient Terra Gold balance.');
        $this->assertDatabaseCount('plot_lease_renewals', 0);
        $this->assertSame(50, app(TerraGoldLedger::class)->starterBalance($user));
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }

    private function register(string $email): string
    {
        return $this->postJson('/api/auth/register', [
            'name' => 'Rent player', 'email' => $email,
            'password' => 'a-long-test-password',
            'password_confirmation' => 'a-long-test-password',
        ])->assertCreated()->json('token');
    }
}
