<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class StarterPlotLease
{
    public function grant(User $user): void
    {
        $territoryId = DB::table('territories')->where('code', 'starter')->value('id');
        $plotId = DB::table('plots')->insertGetId([
            'territory_id' => $territoryId,
            'grid_x' => ((int) $user->id - 1) % 1000,
            'grid_y' => intdiv((int) $user->id - 1, 1000),
            'terrain' => 'farmland',
        ]);
        $now = now('UTC');
        DB::table('plot_leases')->insert([
            'plot_id' => $plotId,
            'owner_user_id' => $user->id,
            'starts_at' => $now,
            'free_rent_until' => $now->copy()->addDays((int) config('game.starter_lease_free_days')),
            'status' => 'active',
        ]);
    }

    /** @return array<string, int|string>|null */
    public function forPlayer(User $user): ?array
    {
        $lease = DB::table('plot_leases as leases')->join('plots', 'plots.id', '=', 'leases.plot_id')
            ->join('territories', 'territories.id', '=', 'plots.territory_id')
            ->where('leases.owner_user_id', $user->id)->where('leases.status', 'active')
            ->orderBy('leases.id')->first([
                'leases.id', 'territories.code', 'plots.grid_x', 'plots.grid_y',
                'plots.terrain', 'leases.starts_at', 'leases.free_rent_until',
            ]);
        if ($lease === null) {
            return null;
        }

        return [
            'leaseId' => (int) $lease->id,
            'territory' => $lease->code,
            'x' => (int) $lease->grid_x,
            'y' => (int) $lease->grid_y,
            'terrain' => $lease->terrain,
            'startsAtUtc' => $lease->starts_at,
            'freeRentUntilUtc' => $lease->free_rent_until,
        ];
    }
}
