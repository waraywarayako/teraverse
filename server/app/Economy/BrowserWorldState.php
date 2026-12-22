<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BrowserWorldState
{
    public function __construct(private readonly StarterPlotLease $leases) {}

    /** @return array<string, mixed> */
    public function forPlayer(User $user, ?int $centerX = null, ?int $centerY = null): array
    {
        $now = now('UTC');
        $plot = $this->leases->forPlayer($user);
        if ($plot === null) {
            return ['serverNowUtc' => $now->toIso8601String(), 'plot' => null,
                'viewport' => null, 'tiles' => [], 'workers' => []];
        }

        $minX = max(0, $plot['x'] - 2);
        $maxX = $plot['x'] + 2;
        $minY = max(0, $plot['y'] - 1);
        $maxY = $plot['y'] + 1;
        $centerX ??= $plot['x'];
        $centerY ??= $plot['y'];
        if ($centerX < $minX || $centerX > $maxX || $centerY < $minY || $centerY > $maxY) {
            throw new InvalidArgumentException('Viewport is outside the starter plot area.');
        }

        $territoryId = DB::table('territories')->where('code', $plot['territory'])->value('id');
        $tiles = DB::table('plots')->join('plot_leases', 'plot_leases.plot_id', '=', 'plots.id')
            ->where('plots.territory_id', $territoryId)
            ->where('plot_leases.status', 'active')
            ->whereBetween('plots.grid_x', [max(0, $centerX - 2), $centerX + 2])
            ->whereBetween('plots.grid_y', [max(0, $centerY - 1), $centerY + 1])
            ->limit(15)->get(['plots.grid_x', 'plots.grid_y', 'plots.terrain', 'plot_leases.owner_user_id'])
            ->map(fn (object $tile): array => [
                'x' => (int) $tile->grid_x,
                'y' => (int) $tile->grid_y,
                'terrain' => $tile->terrain,
                'yours' => (int) $tile->owner_user_id === (int) $user->id,
            ])->all();

        $workers = DB::table('production_workers')->where('owner_user_id', $user->id)
            ->orderBy('starter_slot')->limit(20)->get(['id', 'starter_slot', 'state']);
        $jobs = DB::table('production_jobs')->where('owner_user_id', $user->id)
            ->where('status', 'pending')->whereIn('worker_id', $workers->pluck('id'))
            ->orderByDesc('id')->get(['worker_id', 'recipe_key', 'created_at', 'ready_at', 'next_attempt_at'])
            ->unique('worker_id')->keyBy('worker_id');
        $recentCompletions = DB::table('production_jobs')->where('owner_user_id', $user->id)
            ->where('status', 'completed')->whereIn('worker_id', $workers->pluck('id'))
            ->where('completed_at', '>=', $now->copy()->subSeconds(5))
            ->orderByDesc('id')->get(['worker_id', 'completed_at'])
            ->unique('worker_id')->keyBy('worker_id');

        return [
            'serverNowUtc' => $now->toIso8601String(),
            'plot' => $plot,
            'viewport' => ['x' => $centerX, 'y' => $centerY,
                'minX' => $minX, 'maxX' => $maxX, 'minY' => $minY, 'maxY' => $maxY],
            'tiles' => $tiles,
            'workers' => $workers->map(function (object $worker) use ($jobs, $recentCompletions, $now): array {
                $job = $jobs->get($worker->id);
                $recentCompletion = $recentCompletions->get($worker->id);
                $activity = $worker->state === 'idle' && $recentCompletion !== null ? 'carrying-wheat' : 'idle';
                if ($job !== null && $worker->state === 'busy') {
                    $activity = $now->gte(Carbon::parse($job->ready_at, 'UTC'))
                        ? ($job->next_attempt_at === null ? 'ready' : 'waiting-for-space')
                        : 'growing-wheat';
                }

                return [
                    'slot' => (int) $worker->starter_slot,
                    'state' => $worker->state,
                    'activity' => $activity,
                    'recentCompletedAtUtc' => $recentCompletion === null ? null
                        : Carbon::parse($recentCompletion->completed_at, 'UTC')->utc()->toIso8601String(),
                    'job' => $job === null ? null : [
                        'recipeKey' => $job->recipe_key,
                        'startedAtUtc' => Carbon::parse($job->created_at, 'UTC')->utc()->toIso8601String(),
                        'readyAtUtc' => Carbon::parse($job->ready_at, 'UTC')->utc()->toIso8601String(),
                    ],
                ];
            })->all(),
        ];
    }
}
