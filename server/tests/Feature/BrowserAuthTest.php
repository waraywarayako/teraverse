<?php

namespace Tests\Feature;

use App\Economy\MarketReviewerRoles;
use App\Economy\TerraGoldLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BrowserAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_browser_registration_uses_session_without_creating_a_bearer_token(): void
    {
        $this->get('/play')->assertOk()->assertSee('name="_token"', false)
            ->assertSee('Create a test account');
        $this->assertContains('web', Route::getRoutes()->getByName('play.register')->gatherMiddleware());

        $this->post('/play/register', [
            'name' => 'Tampered', 'email' => 'tampered@example.com',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
            'balanceTG' => 999_999_999,
        ])->assertRedirect()->assertSessionHasErrors('register');
        $this->assertDatabaseCount('users', 0);

        $this->post('/play/register', [
            'name' => 'Browser Player', 'email' => '  BROWSER@EXAMPLE.COM  ',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
        ])->assertRedirect('/play');

        $user = User::where('email', 'browser@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertTrue(Hash::check('a-long-test-password', $user->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('tg_accounts', [
            'account_key' => 'player:'.$user->id.':starter', 'balance_tg' => 100_000,
        ]);
        $this->assertSame(2, DB::table('production_workers')->where('owner_user_id', $user->id)->count());
        $this->assertDatabaseHas('plot_leases', ['owner_user_id' => $user->id, 'status' => 'active']);
        $this->get('/play')->assertOk()->assertSee('Browser Player')->assertSee('100,000')
            ->assertSee('Starter plot')
            ->assertDontSee('Create a test account');
        $this->postJson('/api/production/jobs', [
            'workerId' => DB::table('production_workers')->where('owner_user_id', $user->id)->value('id'),
            'requestKey' => 'browser-no-bearer-001',
        ])->assertForbidden();
        $this->assertDatabaseCount('production_jobs', 0);
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());

        $this->post('/play/logout')->assertRedirect('/play');
        $this->assertGuest('web');
        $this->get('/play')->assertOk()->assertSee('Create a test account');
    }

    public function test_browser_login_is_normalized_and_rejects_role_administrators(): void
    {
        $player = User::factory()->create([
            'email' => 'player@example.com', 'password' => Hash::make('a-long-test-password'),
        ]);
        app(TerraGoldLedger::class)->issueStarter($player);
        $admin = User::factory()->create([
            'email' => 'admin@example.com', 'password' => Hash::make('a-long-test-password'),
        ]);
        app(MarketReviewerRoles::class)->grant($admin, 'Local admin test grant', MarketReviewerRoles::ROLE_ADMIN);

        $this->post('/play/login', [
            'email' => 'admin@example.com', 'password' => 'a-long-test-password',
        ])->assertRedirect()->assertSessionHasErrors('login');
        $this->assertGuest('web');
        $this->post('/play/login', [
            'email' => 'player@example.com', 'password' => 'wrong',
        ])->assertRedirect()->assertSessionHasErrors('login');
        $this->assertGuest('web');
        $this->post('/play/login', [
            'email' => ' PLAYER@EXAMPLE.COM ', 'password' => 'a-long-test-password',
        ])->assertRedirect('/play');
        $this->assertAuthenticatedAs($player, 'web');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_browser_registration_rolls_back_when_starter_issuance_cap_is_full(): void
    {
        config()->set('game.starter_issuance_cap_tg', 100_000);
        $first = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($first);

        $this->post('/play/register', [
            'name' => 'Another Player', 'email' => 'another@example.com',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
        ])->assertRedirect()->assertSessionHasErrors('register');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('plot_leases', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertGuest('web');
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }
}
