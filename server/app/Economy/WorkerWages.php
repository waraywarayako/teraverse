<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class WorkerWages
{
    public function __construct(private readonly TerraGoldLedger $ledger) {}

    public function rulesVersion(): string
    {
        $version = config('game.worker_wage_rules_version');
        if (! is_string($version) || $version === '') {
            throw new RuntimeException('Invalid worker wage rules.');
        }

        return $version;
    }

    /**
     * Credits a finishing job's own prepaid labor share to its worker. The caller's transaction must hold
     * the job and worker locks and record the returned amount on the job.
     *
     * @return ?int Null when the job started before labor was recorded.
     */
    public function creditForJob(object $job, object $worker): ?int
    {
        if ($job->labor_cost_tg === null) {
            return null;
        }
        $wageTG = (int) $job->labor_cost_tg;
        if ($wageTG === 0) {
            return 0;
        }

        $laborId = DB::table('tg_accounts')->where('account_key', 'system:wheat-labor:starter')->value('id');
        $wagesId = DB::table('tg_accounts')->where('account_key', 'system:worker-wages:starter')->value('id');
        if ($laborId === null || $wagesId === null) {
            throw new RuntimeException('Worker wage accounts are missing.');
        }
        $this->ledger->post('production:wage:'.$job->id, 'worker-wage',
            [$laborId => -$wageTG, $wagesId => $wageTG], $this->rulesVersion());
        $updated = DB::table('production_workers')->where('id', $worker->id)
            ->where('wages_earned_tg', $worker->wages_earned_tg)
            ->update(['wages_earned_tg' => (int) $worker->wages_earned_tg + $wageTG]);
        if ($updated !== 1) {
            throw new RuntimeException('Worker changed during wage credit.');
        }

        return $wageTG;
    }
}
