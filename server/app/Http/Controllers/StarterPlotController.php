<?php

namespace App\Http\Controllers;

use App\Economy\StarterPlotLease;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;

class StarterPlotController extends Controller
{
    public function __construct(private readonly StarterPlotLease $plots) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->tokenCan('game:read')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json(['starterPlot' => $this->plots->forPlayer($user)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function renew(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! ($user->currentAccessToken() instanceof PersonalAccessToken) || ! $user->tokenCan('game:play')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (array_diff(array_keys($request->all()), ['requestKey']) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }
        $validated = $request->validate([
            'requestKey' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,80}$/'],
        ]);
        try {
            $renewal = $this->plots->renew($user, $validated['requestKey']);
        } catch (RuntimeException $exception) {
            if (in_array($exception->getMessage(), [
                'Active starter lease not found.', 'Lease is already paid too far ahead.',
                'Insufficient Terra Gold balance.',
            ], true)) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            throw $exception;
        }

        return response()->json([
            'renewal' => [
                'id' => (int) $renewal->id,
                'costTG' => (int) $renewal->amount_tg,
                'periodStartUtc' => $renewal->period_start,
                'paidUntilUtc' => $renewal->paid_until,
                'rulesVersion' => $renewal->rules_version,
            ],
            'starterPlot' => $this->plots->forPlayer($user),
        ])->header('Cache-Control', 'private, no-store');
    }
}
