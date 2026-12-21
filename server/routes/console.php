<?php

use App\Economy\MarketReviewService;
use App\Economy\WheatMarketMonitor;
use App\Economy\WheatMarketRules;
use App\Economy\WheatProductionService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('production:complete-due {--limit=100}', function () {
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
    if ($limit === false || $limit < 1 || $limit > 1000) {
        $this->error('Limit must be an integer from 1 to 1000.');

        return 1;
    }
    $result = app(WheatProductionService::class)->settleDueJobs($limit);
    $this->info('Checked '.$result['checked'].' due wheat jobs; deferred '.$result['deferredForCapacity'].' for full inventory.');

    return 0;
})->purpose('Settle due wheat jobs once using server time');

Schedule::command('production:complete-due --limit=100')->everyMinute()->withoutOverlapping(2);

Schedule::command('market:scan-wheat --days=7')->hourly()->withoutOverlapping(10);

Artisan::command('market:monitor-wheat {--days=7}', function () {
    $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);
    if ($days === false || $days < 1 || $days > 30) {
        $this->error('Days must be an integer from 1 to 30.');

        return 1;
    }

    $this->line(json_encode(app(WheatMarketMonitor::class)->report($days), JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Report settled wheat fill volume and pairs needing manual review');

Artisan::command('market:export-wheat-rules', function () {
    $this->line(json_encode(app(WheatMarketRules::class)->describe(), JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Export current public wheat market limits for local calibration');

Artisan::command('market:scan-wheat {--days=7}', function () {
    $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);
    if ($days === false || $days < 1 || $days > 30) {
        $this->error('Days must be an integer from 1 to 30.');

        return 1;
    }
    $this->line(json_encode(app(MarketReviewService::class)->scanWheat($days), JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Record repeat and two-way wheat trade pairs for manual review');

Artisan::command('market:review-cases {--limit=20}', function () {
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
    if ($limit === false || $limit < 1 || $limit > 100) {
        $this->error('Limit must be an integer from 1 to 100.');

        return 1;
    }
    $this->line(json_encode(app(MarketReviewService::class)->openCases($limit), JSON_THROW_ON_ERROR));

    return 0;
})->purpose('List open market review cases in the local operator console');
