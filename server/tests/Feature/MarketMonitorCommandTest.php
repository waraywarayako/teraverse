<?php

namespace Tests\Feature;

use App\Economy\MarketService;
use App\Economy\TerraGoldLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarketMonitorCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_three_account_cycle_report_requires_two_settled_fills_per_edge_and_changes_nothing(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $third = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        foreach ([$first, $second, $third] as $user) {
            $ledger->issueStarter($user);
        }
        DB::table('player_inventory')->insert([
            'owner_user_id' => $first->id,
            'product_id' => DB::table('market_products')->where('code', 'wheat')->value('id'),
            'quantity' => 2,
            'reserved_quantity' => 0,
        ]);
        $market = app(MarketService::class);
        foreach ([[$first, $second, 'ab'], [$second, $third, 'bc']] as [$seller, $buyer, $edge]) {
            for ($index = 1; $index <= 2; $index++) {
                $market->place($seller, 'sell', 'wheat', 10, 1, 'ring-sell-'.$edge.$index);
                $market->place($buyer, 'buy', 'wheat', 10, 1, 'ring-buy-'.$edge.$index);
            }
        }
        $this->assertSame(0, Artisan::call('market:monitor-wheat-rings'));
        $this->assertSame([], json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['rings']);
        $market->place($third, 'sell', 'wheat', 10, 1, 'ring-sell-ca1');
        $market->place($first, 'buy', 'wheat', 10, 1, 'ring-buy-ca1');
        $this->assertSame(0, Artisan::call('market:monitor-wheat-rings'));
        $this->assertSame([], json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['rings']);
        $market->place($third, 'sell', 'wheat', 10, 1, 'ring-sell-ca2');
        $market->place($first, 'buy', 'wheat', 10, 1, 'ring-buy-ca2');

        $this->assertSame(0, Artisan::call('market:monitor-wheat'));
        $this->assertSame(0, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['signalCount']);
        $postings = DB::table('tg_postings')->count();
        $this->assertSame(0, Artisan::call('market:monitor-wheat-rings', ['--days' => 7, '--limit' => 20]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('wheat', $report['product']);
        $this->assertSame(2, $report['minimumFillsPerEdge']);
        $this->assertCount(1, $report['rings']);
        $this->assertSame([$first->id, $second->id, $third->id], [
            $report['rings'][0]['firstUserId'], $report['rings'][0]['secondUserId'],
            $report['rings'][0]['thirdUserId'],
        ]);
        $this->assertSame([2, 2, 2], [
            $report['rings'][0]['firstEdgeFills'], $report['rings'][0]['secondEdgeFills'],
            $report['rings'][0]['thirdEdgeFills'],
        ]);
        $this->assertSame(6, DB::table('market_fills')->count());
        $this->assertSame($postings, DB::table('tg_postings')->count());
        $this->assertDatabaseCount('market_trade_blocks', 0);
        $this->assertTrue($ledger->reconcile());
        $this->assertSame(1, Artisan::call('market:monitor-wheat-rings', ['--days' => 31]));
        $this->assertSame(1, Artisan::call('market:monitor-wheat-rings', ['--limit' => 0]));
    }

    public function test_operator_report_flags_repeated_and_two_way_pairs_without_changing_trades(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($first);
        $ledger->issueStarter($second);
        DB::table('player_inventory')->insert([
            'owner_user_id' => $first->id,
            'product_id' => DB::table('market_products')->where('code', 'wheat')->value('id'),
            'quantity' => 5,
            'reserved_quantity' => 0,
        ]);

        $market = app(MarketService::class);
        $market->place($first, 'sell', 'wheat', 10, 1, 'monitor-sell-1');
        $market->place($second, 'buy', 'wheat', 10, 1, 'monitor-buy-01');
        $this->assertSame(0, Artisan::call('market:monitor-wheat'));
        $this->assertSame([], json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['signals']);

        for ($index = 2; $index <= 3; $index++) {
            $market->place($first, 'sell', 'wheat', 10, 1, 'monitor-sell-'.$index);
            $market->place($second, 'buy', 'wheat', 10, 1, 'monitor-buy-0'.$index);
        }
        $market->place($second, 'sell', 'wheat', 10, 1, 'monitor-reverse-sell');
        $market->place($first, 'buy', 'wheat', 10, 1, 'monitor-reverse-buy');

        $this->assertSame(0, Artisan::call('market:monitor-wheat', ['--days' => 7]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(4, $report['totalFills']);
        $this->assertSame(4, $report['totalVolume']);
        $this->assertSame(1, $report['signalCount']);
        $this->assertSame(min($first->id, $second->id), $report['signals'][0]['lowerUserId']);
        $this->assertSame(max($first->id, $second->id), $report['signals'][0]['higherUserId']);
        $this->assertTrue($report['signals'][0]['twoWay']);
        $this->assertSame(['repeated-pair', 'two-way-flow'], $report['signals'][0]['reasons']);
        $this->assertSame(4, DB::table('market_fills')->count());
        $this->assertTrue($ledger->reconcile());

        $this->assertSame(1, Artisan::call('market:monitor-wheat', ['--days' => 31]));
    }
}
