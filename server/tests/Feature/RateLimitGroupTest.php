<?php

namespace Tests\Feature;

use App\Economy\StarterPlotLease;
use App\Economy\TerraGoldLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RateLimitGroupTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_throttled_route_names_a_group_with_one_published_limit(): void
    {
        $groups = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'throttle:')) {
                    $parts = explode(',', substr($middleware, strlen('throttle:')));
                    $this->assertCount(3, $parts, $route->uri().' has no rate-limit group.');
                    $groups[$parts[2]][] = $parts[0].'/'.$parts[1];
                }
            }
        }
        $groups = array_map(fn (array $limits): array => array_values(array_unique($limits)), $groups);
        ksort($groups);

        $this->assertSame([
            'auth-login' => ['5/1'],
            'auth-register' => ['5/1'],
            'game-actions' => ['10/1'],
            'land-renewal' => ['5/1'],
            'market-appeals' => ['5/1'],
            'market-reads' => ['30/1'],
            'play-world' => ['30/1'],
            'player-reads' => ['60/1'],
            'review-actions' => ['5/1'],
            'review-reads' => ['30/1'],
        ], $groups);
    }

    public function test_reading_lists_does_not_use_up_action_limits(): void
    {
        $headers = $this->bearerHeaders(User::factory()->create());

        for ($read = 0; $read < 30; $read++) {
            $this->getJson('/api/market/wheat/history', $headers)->assertOk();
        }
        $this->getJson('/api/market/review-notices', $headers)->assertTooManyRequests();

        for ($read = 0; $read < 30; $read++) {
            $this->getJson('/api/admin/market/review-cases', $headers)->assertForbidden();
        }
        $this->getJson('/api/admin/market/role-requests', $headers)->assertTooManyRequests();

        for ($action = 0; $action < 5; $action++) {
            $this->postJson('/api/admin/market/review-cases/1/dismiss', [], $headers)->assertForbidden();
        }
        $this->postJson('/api/admin/market/role-requests', [], $headers)->assertTooManyRequests();

        for ($action = 0; $action < 10; $action++) {
            $this->postJson('/api/supply/wheat/purchase', [], $headers)->assertUnprocessable();
        }
        $this->postJson('/api/production/jobs', [], $headers)->assertTooManyRequests();
        $this->postJson('/api/land/starter/renew', [], $headers)->assertUnprocessable();
    }

    public function test_player_reads_share_one_counter_separate_from_other_groups(): void
    {
        $player = User::factory()->create();
        app(TerraGoldLedger::class)->issueStarter($player);
        app(StarterPlotLease::class)->grant($player);
        $headers = $this->bearerHeaders($player);
        $reads = [
            '/api/auth/me', '/api/wallet/statement', '/api/market/wheat/rules', '/api/supply/wheat',
            '/api/supply/wheat-seeds', '/api/production/state', '/api/land/starter',
        ];

        for ($read = 0; $read < 60; $read++) {
            $this->getJson($reads[$read % count($reads)], $headers)->assertOk();
        }
        foreach ($reads as $uri) {
            $this->getJson($uri, $headers)->assertTooManyRequests()->assertHeader('Retry-After');
        }

        $this->getJson('/api/market/wheat/history', $headers)->assertOk();
        $this->postJson('/api/supply/wheat/purchase', [], $headers)->assertUnprocessable();

        $this->travel(61)->seconds();
        $this->getJson('/api/auth/me', $headers)->assertOk();
    }

    public function test_every_signed_in_api_route_except_logout_has_a_rate_limit(): void
    {
        $unlimited = [];
        foreach (Route::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            if (in_array('auth:sanctum', $middleware, true)
                && preg_grep('/^throttle:/', $middleware) === []) {
                $unlimited[] = $route->uri();
            }
        }

        $this->assertSame(['api/auth/logout'], $unlimited);
    }

    public function test_play_page_and_api_share_one_action_counter_per_player(): void
    {
        $player = User::factory()->create();
        $headers = $this->bearerHeaders($player);

        for ($action = 0; $action < 6; $action++) {
            $this->postJson('/api/supply/wheat/purchase', [], $headers)->assertUnprocessable();
        }

        Auth::forgetGuards();
        $this->actingAs($player, 'web');
        for ($action = 0; $action < 4; $action++) {
            $this->postJson('/play/supply/wheat/purchase')->assertUnprocessable();
        }
        $this->postJson('/play/supply/wheat/purchase')->assertTooManyRequests();

        $this->actingAs(User::factory()->create(), 'web');
        $this->postJson('/play/supply/wheat/purchase')->assertUnprocessable();
    }

    public function test_play_page_and_api_share_one_login_counter_separate_from_registration(): void
    {
        $credentials = ['email' => 'missing@example.com', 'password' => 'wrong'];

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/auth/login', $credentials)->assertUnauthorized();
        }
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post('/play/login', $credentials)->assertRedirect();
        }

        $this->post('/play/login', $credentials)->assertTooManyRequests();
        $this->postJson('/api/auth/login', $credentials)->assertTooManyRequests();
        $this->postJson('/api/auth/register')->assertUnprocessable();
    }

    /** @return array<string, string> */
    private function bearerHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('test', ['game:read', 'game:play'])->plainTextToken];
    }
}
