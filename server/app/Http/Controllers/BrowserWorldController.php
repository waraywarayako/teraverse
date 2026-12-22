<?php

namespace App\Http\Controllers;

use App\Economy\BrowserWorldState;
use App\Economy\MarketReviewerRoles;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class BrowserWorldController extends Controller
{
    public function __construct(
        private readonly BrowserWorldState $world,
        private readonly MarketReviewerRoles $roles,
    ) {}

    public function show(Request $request): JsonResponse
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        /** @var User $user */
        $user = $request->user('web');
        abort_if($this->roles->has($user, MarketReviewerRoles::ROLE_ADMIN), 403);
        if (array_diff(array_keys($request->query()), ['x', 'y']) !== []) {
            return response()->json(['message' => 'Unexpected query fields.'], 422);
        }
        $validated = $request->validate([
            'x' => ['sometimes', 'integer', 'min:0'],
            'y' => ['sometimes', 'integer', 'min:0'],
        ]);
        try {
            $snapshot = $this->world->forPlayer($user, $validated['x'] ?? null, $validated['y'] ?? null);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($snapshot)
            ->header('Cache-Control', 'private, no-store');
    }
}
