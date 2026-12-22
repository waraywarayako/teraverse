<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

class ProductionDueRunRecorder
{
    public function start(): int
    {
        $now = now('UTC');
        DB::table('production_due_runs')->where('started_at', '<', $now->copy()->subDays(30))->delete();

        return DB::table('production_due_runs')->insertGetId([
            'started_at' => $now,
            'status' => 'started',
        ]);
    }

    /** @param array{checked: int, deferredForCapacity: int} $result */
    public function succeeded(int $runId, array $result): void
    {
        DB::table('production_due_runs')->where('id', $runId)->update([
            'finished_at' => now('UTC'),
            'status' => 'succeeded',
            'checked_jobs' => $result['checked'],
            'deferred_jobs' => $result['deferredForCapacity'],
        ]);
    }

    public function failed(int $runId): void
    {
        DB::table('production_due_runs')->where('id', $runId)->update([
            'finished_at' => now('UTC'),
            'status' => 'failed',
        ]);
    }
}
