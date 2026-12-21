<?php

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
