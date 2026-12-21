<?php

namespace App\Http\Controllers;

use App\Economy\MarketReviewerRoles;
use App\Economy\MarketReviewService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;

class MarketReviewController extends Controller
{
    public function __construct(
        private readonly MarketReviewService $reviews,
        private readonly MarketReviewerRoles $roles,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->query()), ['limit']) !== []) {
            return response()->json(['message' => 'Unexpected query fields.'], 422);
        }
        $validated = $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return response()->json(['cases' => $this->reviews->openCases((int) ($validated['limit'] ?? 20))]);
    }

    public function dismiss(Request $request, int $case): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->all()), ['reason']) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }
        $validated = $request->validate([
            'reason' => ['required', 'string', 'regex:/^[A-Za-z0-9 _.,-]{8,120}$/'],
        ]);
        try {
            /** @var User $actor */
            $actor = $request->user();
            $decided = $this->reviews->dismiss($actor, $case, $validated['reason']);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'Market reviewer role required.') {
                return response()->json(['message' => 'Forbidden.'], 403);
            }
            if ($exception->getMessage() === 'Market review case not found.') {
                return response()->json(['message' => 'Not found.'], 404);
            }
            if (in_array($exception->getMessage(), [
                'Market review case already decided.', 'Market review case has a block proposal.',
            ], true)) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            throw $exception;
        }

        return response()->json(['id' => (int) $decided->id, 'status' => $decided->status]);
    }

    public function evidence(Request $request, int $case): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->query()), ['limit', 'beforeId', 'evidenceHash']) !== []) {
            return response()->json(['message' => 'Unexpected query fields.'], 422);
        }
        $validated = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'beforeId' => ['sometimes', 'integer', 'min:1'],
            'evidenceHash' => ['required_with:beforeId', 'regex:/^[a-f0-9]{64}$/'],
        ]);
        try {
            return response()->json($this->reviews->evidence(
                $case, (int) ($validated['limit'] ?? 50),
                isset($validated['beforeId']) ? (int) $validated['beforeId'] : null,
                $validated['evidenceHash'] ?? null,
            ));
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'Market review case not found.') {
                return response()->json(['message' => 'Not found.'], 404);
            }
            if ($exception->getMessage() === 'Market review evidence snapshot is unavailable.') {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            throw $exception;
        }
    }

    private function authorized(Request $request): bool
    {
        /** @var User $user */
        $user = $request->user();

        return $user->currentAccessToken() instanceof PersonalAccessToken
            && $user->tokenCan('market:review') && $this->roles->has($user);
    }
}
