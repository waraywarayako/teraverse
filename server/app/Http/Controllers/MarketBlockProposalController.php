<?php

namespace App\Http\Controllers;

use App\Economy\MarketBlockProposals;
use App\Economy\MarketReviewerRoles;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;

class MarketBlockProposalController extends Controller
{
    public function __construct(
        private readonly MarketBlockProposals $proposals,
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
            'status' => ['sometimes', 'in:pending,approved,rejected,withdrawn'],
        ]);

        return response()->json(['proposals' => $this->proposals->list(
            (int) ($validated['limit'] ?? 20), $validated['status'] ?? 'pending',
        )]);
    }

    public function store(Request $request, int $case): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->all()), ['evidenceHash', 'reason']) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }
        $validated = $request->validate([
            'evidenceHash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reason' => ['required', 'string', 'regex:/^[A-Za-z0-9 _.,-]{8,120}$/'],
        ]);
        try {
            /** @var User $actor */
            $actor = $request->user();
            $proposal = $this->proposals->propose($actor, $case, $validated['evidenceHash'], $validated['reason']);
        } catch (RuntimeException $exception) {
            return $this->decisionError($exception);
        }

        return response()->json($this->proposals->present($proposal));
    }

    public function decide(Request $request, int $proposal): JsonResponse
    {
        if (! $this->authorized($request, 'market:proposal-decide')
            || ! $this->roles->has($request->user(), MarketReviewerRoles::PROPOSAL_APPROVER)) {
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
            $decided = $this->proposals->decide($actor, $proposal, $validated['decision'], $validated['reason']);
        } catch (RuntimeException $exception) {
            return $this->decisionError($exception);
        }

        return response()->json($this->proposals->present($decided));
    }

    private function authorized(Request $request, string $ability = 'market:review'): bool
    {
        /** @var User $user */
        $user = $request->user();

        return $user->currentAccessToken() instanceof PersonalAccessToken
            && $user->tokenCan($ability) && $this->roles->has($user);
    }

    private function decisionError(RuntimeException $exception): JsonResponse
    {
        return match ($exception->getMessage()) {
            'Market reviewer role required.',
            'Market proposal approver role required.' => response()->json(['message' => 'Forbidden.'], 403),
            'Market review case not found.', 'Market block proposal not found.' => response()->json(['message' => 'Not found.'], 404),
            'Market review evidence is no longer open.',
            'Market review evidence snapshot is unavailable.',
            'Market trading pair is already blocked.',
            'Market block proposal already exists.',
            'A second reviewer must decide the proposal.',
            'Market block proposal already decided.' => response()->json(['message' => $exception->getMessage()], 409),
            default => throw $exception,
        };
    }
}
