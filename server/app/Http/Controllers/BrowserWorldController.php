<?php

namespace App\Http\Controllers;

use App\Economy\BrowserWorldState;
use App\Economy\MarketReviewerRoles;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        return response()->json($this->world->forPlayer($user))
            ->header('Cache-Control', 'private, no-store');
    }
}
