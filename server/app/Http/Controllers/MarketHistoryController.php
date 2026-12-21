<?php

namespace App\Http\Controllers;

use App\Economy\WheatMarketHistory;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarketHistoryController extends Controller
{
    public function __construct(private readonly WheatMarketHistory $history) {}

    public function wheat(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->tokenCan('game:read')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->query()), ['days']) !== []) {
            return response()->json(['message' => 'Unexpected query fields.'], 422);
        }

        $validated = $request->validate(['days' => ['sometimes', 'integer', 'min:1', 'max:30']]);

        return response()->json($this->history->daily((int) ($validated['days'] ?? 7)));
    }
}
