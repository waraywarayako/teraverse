<?php

use App\Economy\MarketReviewerRoles;
use App\Economy\MarketReviewService;
use App\Economy\ProductionDueRunRecorder;
use App\Economy\WheatMarketCalibration;
use App\Economy\WheatMarketMonitor;
use App\Economy\WheatMarketRules;
use App\Economy\WheatProductionService;
use App\Economy\WheatProductionStatus;
use App\Economy\WheatSeedRestock;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('production:complete-due {--limit=100}', function () {
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
    if ($limit === false || $limit < 1 || $limit > 1000) {
        $this->error('Limit must be an integer from 1 to 1000.');

        return 1;
    }
    $recorder = app(ProductionDueRunRecorder::class);
    $runId = $recorder->start();
    try {
        $result = app(WheatProductionService::class)->settleDueJobs($limit);
        $recorder->succeeded($runId, $result);
    } catch (Throwable $exception) {
        $recorder->failed($runId);

        throw $exception;
    }
    $this->info('Checked '.$result['checked'].' due wheat jobs; deferred '.$result['deferredForCapacity'].' for full inventory.');

    return 0;
})->purpose('Settle due wheat jobs once using server time');

Schedule::command('production:complete-due --limit=100')->everyMinute()->withoutOverlapping(2);

Artisan::command('production:status', function () {
    $this->line(json_encode(app(WheatProductionStatus::class)->report(), JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Report wheat production backlog without settling jobs');

Artisan::command('production:seed-status', function () {
    $this->line(json_encode(app(WheatSeedRestock::class)->status(), JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Report finite wheat seed reserve and depot balances read-only');

Artisan::command('production:restock-seeds {quantity} {requestKey} {--reason=}', function () {
    $quantity = filter_var($this->argument('quantity'), FILTER_VALIDATE_INT);
    if ($quantity === false) {
        $this->error('Quantity must be an integer.');

        return 1;
    }
    try {
        $event = app(WheatSeedRestock::class)->restock(
            $quantity, $this->argument('requestKey'), $this->option('reason'),
        );
    } catch (RuntimeException $exception) {
        $this->error($exception->getMessage());

        return 1;
    }
    $this->line(json_encode([
        'restockId' => (int) $event->id,
        'quantity' => (int) $event->quantity,
        'reserveRemaining' => (int) $event->reserve_after,
        'depotAvailable' => (int) $event->depot_after,
        'rulesVersion' => $event->rules_version,
    ], JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Move finite seed reserve stock to the local development depot');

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

Artisan::command('market:monitor-wheat-rings {--days=7} {--limit=20}', function () {
    $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
    if ($days === false || $days < 1 || $days > 30 || $limit === false || $limit < 1 || $limit > 100) {
        $this->error('Days must be 1–30 and limit must be 1–100.');

        return 1;
    }

    $this->line(json_encode(app(WheatMarketMonitor::class)->rings($days, $limit), JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Report candidate three-account wheat trade cycles for manual review');

Artisan::command('market:export-wheat-rules', function () {
    $this->line(json_encode(app(WheatMarketRules::class)->describe(), JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Export current public wheat market limits for local calibration');

Artisan::command('market:calibrate-wheat {--days=30} {--batches-per-rent=} {--tool-cost-per-batch-tg=} {--labor-cost-per-batch-tg=}', function () {
    $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);
    if ($days === false || $days < 1 || $days > 30) {
        $this->error('Days must be an integer from 1 to 30.');

        return 1;
    }

    $assumptions = [];
    foreach (['batches-per-rent' => 1, 'tool-cost-per-batch-tg' => 0, 'labor-cost-per-batch-tg' => 0] as $option => $minimum) {
        $raw = $this->option($option);
        $value = $raw === null ? null : filter_var($raw, FILTER_VALIDATE_INT);
        if ($value === false || ($value !== null && ($value < $minimum || $value > 1_000_000))) {
            $this->error($option.' must be an integer from '.$minimum.' to 1000000.');

            return 1;
        }
        $assumptions[] = $value;
    }

    $this->line(json_encode(app(WheatMarketCalibration::class)->report($days, ...$assumptions), JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Compare wheat production batch costs with depot and settled market prices');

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

Artisan::command('market:reviewer-role {email} {action} {--role=market_reviewer} {--reason=}', function () {
    if (! in_array(app()->environment(), ['local', 'testing'], true)) {
        $this->error('Market reviewer role changes are limited to local development.');

        return 1;
    }
    $email = Str::lower(trim($this->argument('email')));
    $action = $this->argument('action');
    $roleCode = $this->option('role');
    $reason = $this->option('reason');
    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255
        || ! in_array($action, ['grant', 'revoke'], true)
        || ! in_array($roleCode, [MarketReviewerRoles::REVIEWER, MarketReviewerRoles::APPEAL_DECIDER,
            MarketReviewerRoles::PROPOSAL_APPROVER, MarketReviewerRoles::ROLE_ADMIN], true)
        || ! is_string($reason)) {
        $this->error('Provide an existing email, grant|revoke, a supported --role and --reason with 8–120 plain characters.');

        return 1;
    }
    $user = User::where('email', $email)->first();
    if ($user === null) {
        $this->error('Market reviewer user was not found.');

        return 1;
    }
    try {
        $roles = app(MarketReviewerRoles::class);
        $changed = $action === 'grant'
            ? $roles->grant($user, $reason, $roleCode)
            : $roles->revoke($user, $reason, $roleCode);
    } catch (RuntimeException $exception) {
        $this->error($exception->getMessage());

        return 1;
    }
    $this->line(json_encode(['userId' => $user->id, 'role' => $roleCode, 'action' => $action,
        'changed' => $changed], JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Grant or revoke the local-only market reviewer role with an audit event');
