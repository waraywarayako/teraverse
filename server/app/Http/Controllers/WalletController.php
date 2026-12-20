<?php

namespace App\Http\Controllers;

use App\Economy\TerraGoldLedger;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(private readonly TerraGoldLedger $ledger) {}

    public function statement(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->tokenCan('game:read')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json($this->ledger->statement($user));
    }
}
