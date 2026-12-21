<?php

namespace App\Http\Controllers;

use App\Economy\MarketReviewAppeals;
use App\Economy\MarketReviewerRoles;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;

class MarketReviewAppealController extends Controller
{
    public function __construct(
        private readonly MarketReviewAppeals $appeals,
        private readonly MarketReviewerRoles $roles,
    ) {}

    public function notices(Request $request): JsonResponse
    {
        if (! $this->authorized($request, 'game:read')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->query()), ['limit']) !== []) {
            return response()->json(['message' => 'Unexpected query fields.'], 422);
        }
        $validated = $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return response()->json(['notices' => $this->appeals->notices(
            $request->user(), (int) ($validated['limit'] ?? 20),
        )]);
    }

    public function appeal(Request $request, int $proposal): JsonResponse
    {
        if (! $this->authorized($request, 'game:play')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->all()), ['reason']) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }
        $validated = $request->validate([
            'reason' => ['required', 'string', 'regex:/^[^\p{C}]{12,500}$/u'],
        ]);
        try {
            /** @var User $actor */
            $actor = $request->user();
            $appeal = $this->appeals->appeal($actor, $proposal, $validated['reason']);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'Market review notice not found.') {
                return response()->json(['message' => 'Not found.'], 404);
            }
            if ($exception->getMessage() === 'Market review appeal already submitted.') {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            throw $exception;
        }

        return response()->json([
            'id' => (int) $appeal->id,
            'proposalId' => (int) $appeal->proposal_id,
            'status' => $appeal->status,
            'reason' => $appeal->reason,
            'submittedAt' => $appeal->created_at,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        if (! $this->authorized($request, 'market:review') || ! $this->roles->has($request->user())) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->query()), ['limit']) !== []) {
            return response()->json(['message' => 'Unexpected query fields.'], 422);
        }
        $validated = $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return response()->json(['appeals' => $this->appeals->pending((int) ($validated['limit'] ?? 20))]);
    }

    public function decide(Request $request, int $appeal): JsonResponse
    {
        if (! $this->authorized($request, 'market:appeal-decide')
            || ! $this->roles->has($request->user())
            || ! $this->roles->has($request->user(), MarketReviewerRoles::APPEAL_DECIDER)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->all()), ['decision', 'reason']) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }
        $validated = $request->validate([
            'decision' => ['required', 'in:accepted,denied'],
            'reason' => ['required', 'string', 'regex:/^[A-Za-z0-9 _.,-]{8,120}$/'],
        ]);
        try {
            /** @var User $reviewer */
            $reviewer = $request->user();
            $decided = $this->appeals->decide($reviewer, $appeal, $validated['decision'], $validated['reason']);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'Market appeal decider roles required.') {
                return response()->json(['message' => 'Forbidden.'], 403);
            }
            if ($exception->getMessage() === 'Market review appeal not found.') {
                return response()->json(['message' => 'Not found.'], 404);
            }
            if (in_array($exception->getMessage(), [
                'An independent reviewer must decide the appeal.',
                'Market review appeal already decided.',
                'Market review recommendation is no longer approved.',
            ], true)) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            throw $exception;
        }

        return response()->json([
            'id' => (int) $decided->id,
            'proposalId' => (int) $decided->proposal_id,
            'status' => $decided->status,
            'reason' => $decided->decision_reason,
            'decidedAt' => $decided->decided_at,
        ]);
    }

    private function authorized(Request $request, string $ability): bool
    {
        /** @var User $user */
        $user = $request->user();

        return $user->currentAccessToken() instanceof PersonalAccessToken && $user->tokenCan($ability);
    }
}
