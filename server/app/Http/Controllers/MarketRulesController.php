<?php

namespace App\Http\Controllers;

use App\Economy\WheatMarketRules;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarketRulesController extends Controller
{
    public function __construct(private readonly WheatMarketRules $rules) {}

    public function wheat(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->tokenCan('game:read')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json($this->rules->describe());
    }
}
