<?php

namespace Tests\Feature;

use App\Economy\MarketReviewerRoles;
use App\Economy\MarketReviewService;
use App\Economy\MarketService;
use App\Economy\TerraGoldLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarketReviewServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_scan_records_idempotent_review_evidence_without_enforcing_a_block(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($seller);
        $ledger->issueStarter($buyer);
        DB::table('player_inventory')->insert([
            'owner_user_id' => $seller->id,
            'product_id' => DB::table('market_products')->where('code', 'wheat')->value('id'),
            'quantity' => 10,
            'reserved_quantity' => 0,
        ]);
        $market = app(MarketService::class);
        for ($index = 1; $index <= 3; $index++) {
            $market->place($seller, 'sell', 'wheat', 10, 1, 'case-sell-00'.$index);
            $market->place($buyer, 'buy', 'wheat', 10, 1, 'case-buy-000'.$index);
        }

        $this->assertSame(0, Artisan::call('market:scan-wheat'));
        $this->assertSame(['periodDays' => 7, 'signals' => 1, 'opened' => 1, 'refreshed' => 0,
            'reopened' => 0, 'unchanged' => 0, 'stale' => 0], json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
        $this->assertDatabaseCount('market_review_cases', 1);
        $this->assertDatabaseCount('market_review_events', 1);
        $case = DB::table('market_review_cases')->first();
        $this->assertSame('open', $case->status);
        $this->assertSame(3, (int) $case->fill_count);
        $this->assertSame(3, (int) $case->volume);
        $this->assertSame('opened', DB::table('market_review_events')->first()->kind);

        $this->assertSame(0, Artisan::call('market:scan-wheat'));
        $this->assertSame(1, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['unchanged']);
        $this->assertDatabaseCount('market_review_events', 1);

        $market->place($seller, 'sell', 'wheat', 10, 1, 'case-sell-004');
        $market->place($buyer, 'buy', 'wheat', 10, 1, 'case-buy-0004');
        $this->assertSame(0, Artisan::call('market:scan-wheat'));
        $this->assertSame(1, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['refreshed']);
        $this->assertDatabaseCount('market_review_events', 2);
        $this->assertDatabaseHas('market_review_cases', ['id' => $case->id, 'fill_count' => 4, 'volume' => 4]);
        $this->assertDatabaseHas('market_review_events', ['case_id' => $case->id, 'kind' => 'refreshed', 'fill_count' => 4]);

        $this->assertSame(0, Artisan::call('market:review-cases'));
        $listed = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(1, $listed);
        $this->assertSame((int) $case->id, $listed[0]['id']);
        $this->assertSame(['repeated-pair'], $listed[0]['reasons']);
        $this->assertDatabaseCount('market_trade_blocks', 0);
        $this->assertTrue($ledger->reconcile());

        $this->assertSame(1, Artisan::call('market:scan-wheat', ['--days' => 31]));
        $this->assertSame(1, Artisan::call('market:review-cases', ['--limit' => 101]));
        $this->assertDatabaseCount('market_review_events', 2);

        $reviewer = User::factory()->create();
        app(MarketReviewerRoles::class)->grant($reviewer, 'Local review test grant');
        $reviews = app(MarketReviewService::class);
        $reviews->dismiss($reviewer, (int) $case->id, 'False positive review');
        $this->assertDatabaseHas('market_review_cases', ['id' => $case->id, 'status' => 'dismissed']);

        $market->place($seller, 'sell', 'wheat', 10, 1, 'case-sell-005');
        $market->place($buyer, 'buy', 'wheat', 10, 1, 'case-buy-0005');
        $this->assertSame(0, Artisan::call('market:scan-wheat'));
        $this->assertSame(1, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['reopened']);
        $this->assertDatabaseHas('market_review_cases', ['id' => $case->id, 'status' => 'open', 'fill_count' => 5]);
        $this->assertDatabaseCount('market_review_events', 3);
        $this->assertDatabaseHas('market_review_events', ['case_id' => $case->id, 'kind' => 'reopened']);
        $reviews->dismiss($reviewer, (int) $case->id, 'Second false positive review');
        $this->assertDatabaseCount('market_review_decisions', 2);
        $this->assertDatabaseCount('market_trade_blocks', 0);
        $this->assertTrue($ledger->reconcile());

        app(MarketReviewerRoles::class)->revoke($reviewer, 'Local review test revoke');
        $this->expectExceptionMessage('Market reviewer role required.');
        $reviews->dismiss($reviewer, (int) $case->id, 'Second false positive review');
    }
}
