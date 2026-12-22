<?php

namespace App\Http\Controllers;

use App\Economy\StarterPlotLease;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        return response()->json(['starterPlot' => $this->plots->forPlayer($user)]);
    }
}
