<?php

namespace Tests\Feature;

use App\Economy\MarketService;
use App\Economy\PlayerRegistration;
use App\Economy\StarterPlotLease;
use App\Economy\TerraGoldLedger;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WheatMarketCalibrationCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_calibration_uses_current_rules_and_reports_no_trades_honestly(): void
    {
        $this->assertSame(0, Artisan::call('market:calibrate-wheat'));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('wheat', $report['product']);
        $this->assertSame(30, $report['periodDays']);
        $this->assertSame('market-3', $report['marketRulesVersion']);
        $this->assertSame(['recipeKey' => 'grow-wheat', 'outputQuantity' => 100,
            'costTG' => 50, 'ownedStartCostTG' => 45, 'generalOperationsCostTG' => 40,
            'toolUpkeepCostTG' => 2, 'laborCostTG' => 3, 'expenseRulesVersion' => 'wheat-expense-1',
            'durationMinutes' => 10, 'inputProduct' => 'wheat-seed',
            'inputQuantity' => 1, 'inputCostTG' => 5,
            'rulesVersion' => 'wheat-production-5'], $report['recipe']);
        $this->assertSame(10, $report['depot']['unitPriceTG']);
        $this->assertSame(100_000, $report['seedDepot']['availableQuantity']);
        $this->assertSame(5, $report['seedDepot']['unitPriceTG']);
        $this->assertSame([
            'completedTerms' => 0, 'paidRentTG' => 0, 'wheatJobsStarted' => 0,
            'jobsPerTermMilli' => null, 'paidRentMilliTGPerJob' => null,
            'sampleLimit' => 500, 'sampleTruncated' => false,
        ], $report['paidRentActivity']);
        $this->assertSame([
            'recipeChargeTG' => 50, 'seedCostTG' => 5, 'operationsChargeTG' => 45,
            'recipeToolUpkeepTG' => 2, 'recipeLaborTG' => 3, 'recipeGeneralOperationsTG' => 40,
            'hypotheticalToolLaborIsAdditional' => true,
            'landRentTGPerTerm' => 100, 'landRentDaysPerTerm' => 7,
            'batchesPerRentTerm' => null, 'landRentMilliTGPerBatch' => null,
            'toolCostTGPerBatch' => null, 'laborCostTGPerBatch' => null,
            'scenarioCostMilliTGPerBatch' => null, 'scenarioInputsProvided' => false,
            'stillUnpriced' => ['utilities', 'transport', 'storage', 'spoilage', 'unsold stock'],
        ], $report['costScenario']);
        $this->assertSame([
            'jobsStarted' => 0, 'toolUpkeepTG' => 0, 'laborTG' => 0,
            'toolUpkeepMilliTGPerJob' => null, 'laborMilliTGPerJob' => null,
            'expenseRulesVersions' => [], 'starterToolUses' => 0, 'starterToolsUsed' => 0,
        ], $report['recordedJobExpenses']);
        $this->assertSame([
            'durabilityUses' => 20, 'rulesVersion' => 'starter-tool-2', 'repairs' => 0, 'automaticRepairs' => 0, 'repairedUses' => 0,
            'upkeepSpentTG' => 0, 'wornOutTools' => 0, 'upkeepHeldForToolsTG' => 0,
            'upkeepAccountTG' => 0, 'reconciles' => true,
        ], $report['toolMaintenance']);
        $this->assertSame([
            'rulesVersion' => 'worker-wage-1', 'jobsPaid' => 0, 'wagesTG' => 0,
            'wagesEarnedByWorkersTG' => 0, 'wagesAccountTG' => 0, 'reconciles' => true,
        ], $report['workerWages']);
        $this->assertSame(0, $report['observedFills']['fillCount']);
        $this->assertNull($report['observedFills']['weightedUnitPriceTG']);
        $this->assertCount(3, $report['batchQuotes']);
        $this->assertSame([
            'reference' => 'depotPrice', 'unitPriceTG' => 10, 'withinMarketBand' => true,
            'settlementPossible' => true, 'grossTG' => 1000,
            'saleTaxTG' => 20, 'marketFeeTG' => 10, 'sellerNetTG' => 970,
            'afterRecipeCostTG' => 920,
            'afterScenarioCostMilliTG' => null,
        ], $report['batchQuotes'][1]);

        $this->assertSame(1, Artisan::call('market:calibrate-wheat', ['--days' => 0]));
        $this->assertSame(1, Artisan::call('market:calibrate-wheat', ['--days' => 31]));
        $this->assertSame(1, Artisan::call('market:calibrate-wheat', ['--batches-per-rent' => 0]));
        $this->assertSame(1, Artisan::call('market:calibrate-wheat', ['--tool-cost-per-batch-tg' => -1]));
        $this->assertSame(1, Artisan::call('market:calibrate-wheat', ['--labor-cost-per-batch-tg' => 'bad']));
        $this->assertSame(0, Artisan::call('market:calibrate-wheat', [
            '--batches-per-rent' => 3, '--tool-cost-per-batch-tg' => 0, '--labor-cost-per-batch-tg' => 0,
        ]));
        $rounded = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(33_334, $rounded['costScenario']['landRentMilliTGPerBatch']);
        $this->assertSame(83_334, $rounded['costScenario']['scenarioCostMilliTGPerBatch']);
        $this->assertNull($rounded['observedFills']['weightedUnitPriceTG']);

        config()->set('game.wheat_production_output', 1);
        config()->set('game.sale_tax_bps', 5000);
        config()->set('game.market_fee_bps', 5000);
        config()->set('game.wheat_market_max_unit_price_tg', 5);
        $this->assertSame(0, Artisan::call('market:calibrate-wheat'));
        $changed = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertFalse($changed['batchQuotes'][0]['settlementPossible']);
        $this->assertNull($changed['batchQuotes'][0]['sellerNetTG']);
        $this->assertFalse($changed['batchQuotes'][1]['withinMarketBand']);
    }

    public function test_calibration_uses_only_settled_fills_in_selected_window(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $ledger = app(TerraGoldLedger::class);
        $ledger->issueStarter($seller);
        $ledger->issueStarter($buyer);
        DB::table('player_inventory')->insert([
            'owner_user_id' => $seller->id,
            'product_id' => DB::table('market_products')->where('code', 'wheat')->value('id'),
            'quantity' => 6,
            'reserved_quantity' => 0,
        ]);

        $market = app(MarketService::class);
        foreach ([[10, 2], [20, 3], [200, 1]] as $index => [$price, $quantity]) {
            $market->place($seller, 'sell', 'wheat', $price, $quantity, 'calibration-sell-'.$index);
            $market->place($buyer, 'buy', 'wheat', $price, $quantity, 'calibration-buy-'.$index);
        }
        $oldFillId = DB::table('market_fills')->orderByDesc('id')->value('id');
        DB::table('market_fills')->where('id', $oldFillId)->update(['created_at' => now('UTC')->subDays(31)]);
        $postings = DB::table('tg_postings')->count();

        $this->assertSame(0, Artisan::call('market:calibrate-wheat', [
            '--days' => 7, '--batches-per-rent' => 80,
            '--tool-cost-per-batch-tg' => 2, '--labor-cost-per-batch-tg' => 3,
        ]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(1250, $report['costScenario']['landRentMilliTGPerBatch']);
        $this->assertSame(56_250, $report['costScenario']['scenarioCostMilliTGPerBatch']);
        $this->assertTrue($report['costScenario']['scenarioInputsProvided']);
        $this->assertSame(2, $report['observedFills']['fillCount']);
        $this->assertSame(5, $report['observedFills']['volume']);
        $this->assertSame(80, $report['observedFills']['grossTG']);
        $this->assertSame(10, $report['observedFills']['lowUnitPriceTG']);
        $this->assertSame(20, $report['observedFills']['highUnitPriceTG']);
        $this->assertSame(16, $report['observedFills']['weightedUnitPriceTG']);
        $this->assertSame([
            'reference' => 'observedWeighted', 'unitPriceTG' => 16, 'withinMarketBand' => true,
            'settlementPossible' => true, 'grossTG' => 1600,
            'saleTaxTG' => 32, 'marketFeeTG' => 16, 'sellerNetTG' => 1552,
            'afterRecipeCostTG' => 1502,
            'afterScenarioCostMilliTG' => 1_495_750,
        ], $report['batchQuotes'][3]);
        $this->assertSame($postings, DB::table('tg_postings')->count());
        $this->assertTrue($ledger->reconcile());
    }

    public function test_paid_rent_activity_counts_only_jobs_started_in_completed_paid_terms(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00 UTC'));
        $registration = app(PlayerRegistration::class);
        $first = $registration->register('First farmer', 'first-rent-activity@example.com', 'a-long-test-password');
        $second = $registration->register('Second farmer', 'second-rent-activity@example.com', 'a-long-test-password');
        $workers = DB::table('production_workers')->whereIn('owner_user_id', [$first->id, $second->id])
            ->orderBy('owner_user_id')->get(['id', 'owner_user_id']);
        $production = app(WheatProductionService::class);
        $production->start($second, (int) $workers->firstWhere('owner_user_id', $second->id)->id, 'free-job-001');

        $this->travelTo(Carbon::parse('2026-12-09 10:00:00 UTC'));
        $leases = app(StarterPlotLease::class);
        $leases->renew($first, 'first-rent-001');
        $leases->renew($second, 'second-rent-001');

        $this->travelTo(Carbon::parse('2026-12-10 10:00:00 UTC'));
        $production->start($first, (int) $workers->firstWhere('owner_user_id', $first->id)->id, 'paid-job-001');
        $postings = DB::table('tg_postings')->count();

        $this->travelTo(Carbon::parse('2026-12-18 10:00:00 UTC'));
        $this->assertSame(0, Artisan::call('market:calibrate-wheat', ['--days' => 30]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([
            'completedTerms' => 2, 'paidRentTG' => 200, 'wheatJobsStarted' => 1,
            'jobsPerTermMilli' => 500, 'paidRentMilliTGPerJob' => 200_000,
            'sampleLimit' => 500, 'sampleTruncated' => false,
        ], $report['paidRentActivity']);

        $this->assertSame(0, Artisan::call('market:calibrate-wheat', ['--days' => 6]));
        $short = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(2, $short['paidRentActivity']['completedTerms']);
        $this->assertSame(1, $short['paidRentActivity']['wheatJobsStarted']);

        $this->assertSame(0, Artisan::call('market:calibrate-wheat', ['--days' => 1]));
        $short = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(0, $short['paidRentActivity']['completedTerms']);
        $this->assertNull($short['paidRentActivity']['paidRentMilliTGPerJob']);
        $this->assertSame($postings, DB::table('tg_postings')->count());
        $this->assertTrue(app(TerraGoldLedger::class)->reconcile());
    }
}
