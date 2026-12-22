<?php

namespace App\Economy;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class WheatProductionStatus
{
    /** @return array<string, mixed> */
    public function report(): array
    {
        $now = now('UTC');
        $pending = $this->jobs()->where('status', 'pending');
        $ready = (clone $pending)->where('ready_at', '<=', $now)
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now);
            });
        $lastRun = DB::table('production_due_runs')->orderByDesc('id')->first();

        return [
            'product' => 'wheat',
            'checkedAtUtc' => $now->toDateTimeString(),
            'pending' => (clone $pending)->count(),
            'ready' => (clone $ready)->count(),
            'waitingForRetry' => (clone $pending)->where('ready_at', '<=', $now)
                ->where('next_attempt_at', '>', $now)->count(),
            'future' => (clone $pending)->where('ready_at', '>', $now)->count(),
            'oldestReadyAt' => (clone $ready)->min('ready_at'),
            'completedLast24Hours' => $this->jobs()->where('status', 'completed')
                ->where('completed_at', '>=', $now->copy()->subDay())->count(),
            'lastDueRun' => $lastRun === null ? null : [
                'startedAtUtc' => $lastRun->started_at,
                'finishedAtUtc' => $lastRun->finished_at,
                'status' => $lastRun->status,
                'checkedJobs' => $lastRun->checked_jobs,
                'deferredJobs' => $lastRun->deferred_jobs,
            ],
            'lastSuccessfulDueRunAtUtc' => DB::table('production_due_runs')
                ->where('status', 'succeeded')->max('finished_at'),
        ];
    }

    private function jobs(): Builder
    {
        return DB::table('production_jobs')->where('recipe_key', 'grow-wheat');
    }
}
