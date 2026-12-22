<?php

namespace App\Economy;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class WheatProductionStatus
{
    /** @return array{product: string, checkedAtUtc: string, pending: int, ready: int, waitingForRetry: int, future: int, oldestReadyAt: ?string, completedLast24Hours: int} */
    public function report(): array
    {
        $now = now('UTC');
        $pending = $this->jobs()->where('status', 'pending');
        $ready = (clone $pending)->where('ready_at', '<=', $now)
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now);
            });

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
        ];
    }

    private function jobs(): Builder
    {
        return DB::table('production_jobs')->where('recipe_key', 'grow-wheat');
    }
}
