<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OfflineProductionReport
{
    /** @return array{jobs: list<array{id: int, outputQuantity: int, completedAt: string}>, totalOutputQuantity: int, hasMore: bool} */
    public function unseen(User $user, int $limit = 20): array
    {
        if ($limit < 1 || $limit > 20) {
            throw new RuntimeException('Offline production report limit must be 1 to 20.');
        }

        $rows = DB::table('production_jobs as job')
            ->leftJoin('production_report_acknowledgements as acknowledgement',
                'acknowledgement.job_id', '=', 'job.id')
            ->where('job.owner_user_id', $user->id)
            ->where('job.recipe_key', 'grow-wheat')
            ->where('job.status', 'completed')
            ->whereNull('acknowledgement.job_id')
            ->orderBy('job.completed_at')->orderBy('job.id')
            ->limit($limit + 1)
            ->get(['job.id', 'job.output_quantity', 'job.completed_at']);
        $hasMore = $rows->count() > $limit;
        $jobs = $rows->take($limit)->map(fn (object $row): array => [
            'id' => (int) $row->id,
            'outputQuantity' => (int) $row->output_quantity,
            'completedAt' => $row->completed_at,
        ])->all();

        return [
            'jobs' => $jobs,
            'totalOutputQuantity' => array_sum(array_column($jobs, 'outputQuantity')),
            'hasMore' => $hasMore,
        ];
    }

    /** @param list<int> $jobIds */
    public function acknowledge(User $user, array $jobIds): int
    {
        if ($jobIds === [] || count($jobIds) > 20) {
            throw new RuntimeException('Invalid production report job selection.');
        }
        foreach ($jobIds as $jobId) {
            if (! is_int($jobId) || $jobId < 1) {
                throw new RuntimeException('Invalid production report job selection.');
            }
        }
        if (count($jobIds) !== count(array_unique($jobIds))) {
            throw new RuntimeException('Invalid production report job selection.');
        }

        return DB::transaction(function () use ($user, $jobIds): int {
            $ownedJobs = DB::table('production_jobs')
                ->where('owner_user_id', $user->id)
                ->where('recipe_key', 'grow-wheat')
                ->where('status', 'completed')
                ->whereIn('id', $jobIds)
                ->pluck('id')->map(fn (int $id): int => $id)->all();
            if (count($ownedJobs) !== count($jobIds)) {
                throw new RuntimeException('Completed production job not found for player.');
            }

            $now = now('UTC');
            $rows = array_map(fn (int $jobId): array => [
                'job_id' => $jobId,
                'owner_user_id' => $user->id,
                'acknowledged_at' => $now,
            ], $ownedJobs);

            return DB::table('production_report_acknowledgements')->insertOrIgnore($rows);
        });
    }
}
