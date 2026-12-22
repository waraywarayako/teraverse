<?php

namespace App\Http\Controllers;

use App\Economy\NpcSupplyService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;

class SupplyController extends Controller
{
    public function __construct(private readonly NpcSupplyService $supply) {}

    public function wheat(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->tokenCan('game:read')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json($this->supply->wheat());
    }

    public function wheatSeeds(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->tokenCan('game:read')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json($this->supply->wheatSeeds());
    }

    public function purchaseWheat(Request $request): JsonResponse
    {
        return $this->purchase($request, false);
    }

    public function purchaseWheatSeeds(Request $request): JsonResponse
    {
        return $this->purchase($request, true);
    }

    private function purchase(Request $request, bool $seeds): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->currentAccessToken() instanceof PersonalAccessToken || ! $user->tokenCan('game:play')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->all()), ['quantity', 'requestKey']) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'requestKey' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,80}$/'],
        ]);

        try {
            $purchase = $seeds
                ? $this->supply->purchaseWheatSeeds($user, $validated['quantity'], $validated['requestKey'])
                : $this->supply->purchaseWheat($user, $validated['quantity'], $validated['requestKey']);
        } catch (RuntimeException $exception) {
            if (in_array($exception->getMessage(), [
                'NPC wheat stock is exhausted.', 'NPC wheat seed stock is exhausted.',
                'Insufficient Terra Gold balance.', 'Supply request key was reused with different terms.',
                'Wheat inventory capacity exceeded.', 'Wheat seed inventory capacity exceeded.',
            ], true)) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            throw $exception;
        }

        return response()->json([
            'purchaseId' => (int) $purchase->id,
            'product' => $seeds ? 'wheat-seed' : 'wheat',
            'quantity' => (int) $purchase->quantity,
            'unitPriceTG' => (int) $purchase->unit_price_tg,
            'totalTG' => (int) $purchase->total_tg,
        ]);
    }
}
