<?php

namespace App\Http\Controllers;

use App\Economy\MarketReviewerRoles;
use App\Economy\MarketRoleChangeRequests;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;

class MarketRoleChangeController extends Controller
{
    public function __construct(
        private readonly MarketRoleChangeRequests $changes,
        private readonly MarketReviewerRoles $roles,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->query()), ['limit', 'status']) !== []) {
            return response()->json(['message' => 'Unexpected query fields.'], 422);
        }
        $validated = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:pending,approved,rejected'],
        ]);

        return response()->json(['requests' => $this->changes->list(
            (int) ($validated['limit'] ?? 20), $validated['status'] ?? 'pending',
        )]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->all()), ['targetUserId', 'role', 'action', 'reason', 'requestKey']) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }
        $validated = $request->validate([
            'targetUserId' => ['required', 'integer', 'min:1'],
            'role' => ['required', 'in:market_reviewer,market_appeal_decider,market_proposal_approver'],
            'action' => ['required', 'in:grant,revoke'],
            'reason' => ['required', 'string', 'regex:/^[A-Za-z0-9 _.,-]{8,120}$/'],
            'requestKey' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
        ]);
        try {
            /** @var User $actor */
            $actor = $request->user();
            $created = $this->changes->propose($actor, (int) $validated['targetUserId'],
                $validated['role'], $validated['action'], $validated['reason'], $validated['requestKey']);
        } catch (RuntimeException $exception) {
            return $this->changeError($exception);
        }

        return response()->json($this->changes->present($created));
    }

    public function decide(Request $request, int $roleRequest): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->all()), ['decision', 'reason']) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }
        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['required', 'string', 'regex:/^[A-Za-z0-9 _.,-]{8,120}$/'],
        ]);
        try {
            /** @var User $actor */
            $actor = $request->user();
            $decided = $this->changes->decide($actor, $roleRequest,
                $validated['decision'], $validated['reason']);
        } catch (RuntimeException $exception) {
            return $this->changeError($exception);
        }

        return response()->json($this->changes->present($decided));
    }

    private function authorized(Request $request): bool
    {
        /** @var User $user */
        $user = $request->user();

        return $user->currentAccessToken() instanceof PersonalAccessToken
            && $user->tokenCan('market:roles')
            && $this->roles->has($user, MarketReviewerRoles::ROLE_ADMIN);
    }

    private function changeError(RuntimeException $exception): JsonResponse
    {
        return match ($exception->getMessage()) {
            'Market role administrator required.' => response()->json(['message' => 'Forbidden.'], 403),
            'Market role target not found.', 'Market role request not found.' => response()->json(['message' => 'Not found.'], 404),
            'Market role request key already used.', 'Market role target is not eligible.',
            'An independent role administrator must decide.',
            'Market role request already decided.' => response()->json(['message' => $exception->getMessage()], 409),
            default => throw $exception,
        };
    }
}
