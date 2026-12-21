<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarketReviewService
{
    public function __construct(
        private readonly WheatMarketMonitor $monitor,
        private readonly MarketReviewerRoles $reviewerRoles,
    ) {}

    /** @return array{periodDays: int, signals: int, opened: int, refreshed: int, reopened: int, unchanged: int, stale: int} */
    public function scanWheat(int $periodDays): array
    {
        $result = ['periodDays' => $periodDays, 'signals' => 0, 'opened' => 0,
            'refreshed' => 0, 'reopened' => 0, 'unchanged' => 0, 'stale' => 0];
        $asOfDate = now('UTC')->toDateString();
        foreach ($this->monitor->signals($periodDays) as $signal) {
            $result['signals']++;
            $evidence = [
                'periodDays' => $periodDays,
                'asOfDate' => $asOfDate,
                'lastFillId' => $signal['lastFillId'],
                'fillCount' => $signal['fillCount'],
                'volume' => $signal['volume'],
                'reasons' => $signal['reasons'],
            ];
            $hash = hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR));
            $outcome = DB::transaction(function () use ($signal, $evidence, $hash): string {
                $now = now('UTC');
                $inserted = DB::table('market_review_cases')->insertOrIgnore([
                    'lower_user_id' => $signal['lowerUserId'],
                    'higher_user_id' => $signal['higherUserId'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $case = DB::table('market_review_cases')
                    ->where('lower_user_id', $signal['lowerUserId'])
                    ->where('higher_user_id', $signal['higherUserId'])
                    ->lockForUpdate()->first();
                if ($case === null) {
                    throw new RuntimeException('Market review case was not created.');
                }
                if ((int) $case->last_fill_id > $signal['lastFillId']) {
                    return 'stale';
                }
                if ($case->evidence_hash === $hash) {
                    return 'unchanged';
                }

                $reopened = $case->status === 'dismissed' && $signal['lastFillId'] > (int) $case->last_fill_id;
                $kind = $inserted === 1 ? 'opened' : ($reopened ? 'reopened' : 'refreshed');
                DB::table('market_review_cases')->where('id', $case->id)->update([
                    'status' => $reopened ? 'open' : $case->status,
                    'last_fill_id' => $signal['lastFillId'],
                    'fill_count' => $signal['fillCount'],
                    'volume' => $signal['volume'],
                    'evidence_hash' => $hash,
                    'reasons' => json_encode($signal['reasons'], JSON_THROW_ON_ERROR),
                    'updated_at' => $now,
                ]);
                DB::table('market_review_events')->insert([
                    'case_id' => $case->id,
                    'kind' => $kind,
                    'evidence_hash' => $hash,
                    'period_days' => $evidence['periodDays'],
                    'as_of_date' => $evidence['asOfDate'],
                    'last_fill_id' => $evidence['lastFillId'],
                    'fill_count' => $evidence['fillCount'],
                    'volume' => $evidence['volume'],
                    'reasons' => json_encode($evidence['reasons'], JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return $kind;
            }, attempts: 3);
            $result[$outcome]++;
        }

        return $result;
    }

    /** @return list<array{id: int, lowerUserId: int, higherUserId: int, lastFillId: int, fillCount: int, volume: int, reasons: list<string>, updatedAt: string}> */
    public function openCases(int $limit): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new RuntimeException('Review case limit must be 1 to 100.');
        }

        return DB::table('market_review_cases')->where('status', 'open')
            ->orderByDesc('updated_at')->orderByDesc('id')->limit($limit)->get()
            ->map(fn (object $case): array => [
                'id' => (int) $case->id,
                'lowerUserId' => (int) $case->lower_user_id,
                'higherUserId' => (int) $case->higher_user_id,
                'lastFillId' => (int) $case->last_fill_id,
                'fillCount' => (int) $case->fill_count,
                'volume' => (int) $case->volume,
                'reasons' => json_decode($case->reasons, true, flags: JSON_THROW_ON_ERROR),
                'updatedAt' => $case->updated_at,
            ])->all();
    }

    public function dismiss(User $actor, int $caseId, string $reason): object
    {
        if ($caseId < 1 || ! preg_match('/^[A-Za-z0-9 _.,-]{8,120}$/', $reason)) {
            throw new RuntimeException('Invalid market review decision.');
        }

        return DB::transaction(function () use ($actor, $caseId, $reason): object {
            if (DB::table('users')->where('id', $actor->id)->lockForUpdate()->first() === null
                || ! $this->reviewerRoles->has($actor)) {
                throw new RuntimeException('Market reviewer role required.');
            }
            $case = DB::table('market_review_cases')->where('id', $caseId)->lockForUpdate()->first();
            if ($case === null) {
                throw new RuntimeException('Market review case not found.');
            }
            if ($case->status === 'dismissed') {
                $decision = DB::table('market_review_decisions')->where('case_id', $caseId)
                    ->where('evidence_hash', $case->evidence_hash)
                    ->where('action', 'dismissed')->first();
                if ($decision !== null && (int) $decision->actor_user_id === (int) $actor->id
                    && $decision->reason === $reason) {
                    return $case;
                }

                throw new RuntimeException('Market review case already decided.');
            }
            if ($case->status !== 'open') {
                throw new RuntimeException('Market review case already decided.');
            }

            $now = now('UTC');
            DB::table('market_review_cases')->where('id', $caseId)->update([
                'status' => 'dismissed', 'updated_at' => $now,
            ]);
            DB::table('market_review_decisions')->insert([
                'case_id' => $caseId,
                'actor_user_id' => $actor->id,
                'action' => 'dismissed',
                'evidence_hash' => $case->evidence_hash,
                'reason' => $reason,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table('market_review_cases')->where('id', $caseId)->first();
        }, attempts: 3);
    }
}
