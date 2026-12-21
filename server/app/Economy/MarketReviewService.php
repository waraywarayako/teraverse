<?php

namespace App\Economy;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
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

    /** @return array<string, mixed> */
    public function evidence(int $caseId, int $limit, ?int $beforeId, ?string $evidenceHash = null): array
    {
        if ($caseId < 1 || $limit < 1 || $limit > 100 || ($beforeId !== null && $beforeId < 1)
            || ($beforeId !== null && $evidenceHash === null)
            || ($evidenceHash !== null && ! preg_match('/^[a-f0-9]{64}$/', $evidenceHash))) {
            throw new RuntimeException('Invalid market review evidence query.');
        }
        $case = DB::table('market_review_cases')->where('id', $caseId)->first();
        if ($case === null) {
            throw new RuntimeException('Market review case not found.');
        }
        $event = DB::table('market_review_events')->where('case_id', $caseId)
            ->where('evidence_hash', $evidenceHash ?? $case->evidence_hash)->first();
        if ($event === null) {
            throw new RuntimeException('Market review evidence snapshot is unavailable.');
        }
        $start = CarbonImmutable::parse($event->as_of_date, 'UTC')->startOfDay()
            ->subDays((int) $event->period_days - 1);
        $end = CarbonImmutable::parse($event->as_of_date, 'UTC')->startOfDay()->addDay();
        $query = DB::table('market_fills as fill')
            ->join('market_orders as buy', 'buy.id', '=', 'fill.buy_order_id')
            ->join('market_orders as sell', 'sell.id', '=', 'fill.sell_order_id')
            ->join('market_products as product', 'product.id', '=', 'fill.product_id')
            ->where('product.code', 'wheat')
            ->where('fill.id', '<=', $event->last_fill_id)
            ->where('fill.created_at', '>=', $start)
            ->where('fill.created_at', '<', $end)
            ->where(function (Builder $pair) use ($case): void {
                $pair->where(function (Builder $direction) use ($case): void {
                    $direction->where('buy.owner_user_id', $case->lower_user_id)
                        ->where('sell.owner_user_id', $case->higher_user_id);
                })->orWhere(function (Builder $direction) use ($case): void {
                    $direction->where('buy.owner_user_id', $case->higher_user_id)
                        ->where('sell.owner_user_id', $case->lower_user_id);
                });
            });
        if ($beforeId !== null) {
            $query->where('fill.id', '<', $beforeId);
        }
        $rows = $query->orderByDesc('fill.id')->limit($limit + 1)
            ->get(['fill.id', 'fill.buy_order_id', 'fill.sell_order_id', 'buy.owner_user_id as buyer_user_id',
                'sell.owner_user_id as seller_user_id', 'fill.quantity', 'fill.unit_price_tg',
                'fill.gross_tg', 'fill.created_at']);
        $hasMore = $rows->count() > $limit;
        $fills = $rows->take($limit)->map(fn (object $fill): array => [
            'id' => (int) $fill->id,
            'buyOrderId' => (int) $fill->buy_order_id,
            'sellOrderId' => (int) $fill->sell_order_id,
            'buyerUserId' => (int) $fill->buyer_user_id,
            'sellerUserId' => (int) $fill->seller_user_id,
            'quantity' => (int) $fill->quantity,
            'unitPriceTG' => (int) $fill->unit_price_tg,
            'grossTG' => (int) $fill->gross_tg,
            'createdAt' => $fill->created_at,
        ])->values()->all();

        return [
            'caseId' => (int) $case->id,
            'status' => $case->status,
            'eventId' => (int) $event->id,
            'kind' => $event->kind,
            'evidenceHash' => $event->evidence_hash,
            'periodDays' => (int) $event->period_days,
            'asOfDate' => $event->as_of_date,
            'lastFillId' => (int) $event->last_fill_id,
            'fillCount' => (int) $event->fill_count,
            'volume' => (int) $event->volume,
            'reasons' => json_decode($event->reasons, true, flags: JSON_THROW_ON_ERROR),
            'recordedAt' => $event->created_at,
            'fills' => $fills,
            'nextBeforeId' => $hasMore ? end($fills)['id'] : null,
        ];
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
            if (DB::table('market_block_proposals')->where('case_id', $caseId)
                ->where('evidence_hash', $case->evidence_hash)
                ->whereIn('status', ['pending', 'approved'])->exists()) {
                throw new RuntimeException('Market review case has a block proposal.');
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
