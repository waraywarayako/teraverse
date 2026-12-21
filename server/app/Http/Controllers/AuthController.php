<?php

namespace App\Http\Controllers;

use App\Economy\MarketReviewerRoles;
use App\Economy\TerraGoldLedger;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use OverflowException;

class AuthController extends Controller
{
    public function __construct(
        private readonly TerraGoldLedger $ledger,
        private readonly WheatProductionService $production,
        private readonly MarketReviewerRoles $reviewerRoles,
    ) {}

    public function register(Request $request): JsonResponse
    {
        if ($unexpected = $this->rejectUnexpectedFields($request, ['name', 'email', 'password', 'password_confirmation'])) {
            return $unexpected;
        }

        $this->normalizeEmail($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        /** @var array{user: User, token: string} $created */
        try {
            $created = DB::transaction(function () use ($validated): array {
                $user = User::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                ]);
                $this->ledger->issueStarter($user);
                $this->production->grantStarterWorkers($user);

                return [
                    'user' => $user,
                    'token' => $user->createToken('terraverse-client', ['game:read', 'game:play'], now()->addDays(30))->plainTextToken,
                ];
            });
        } catch (OverflowException) {
            return response()->json(['message' => 'Registration is temporarily unavailable.'], 503);
        }

        return response()->json(['user' => $this->publicUser($created['user']), 'token' => $created['token']], 201);
    }

    public function login(Request $request): JsonResponse
    {
        if ($unexpected = $this->rejectUnexpectedFields($request, ['email', 'password'])) {
            return $unexpected;
        }

        $this->normalizeEmail($request);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        $isRoleAdmin = $this->reviewerRoles->has($user, MarketReviewerRoles::ROLE_ADMIN);
        $abilities = $isRoleAdmin ? ['market:roles'] : ['game:read', 'game:play'];
        if (! $isRoleAdmin && $this->reviewerRoles->has($user)) {
            $abilities[] = 'market:review';
            if ($this->reviewerRoles->has($user, MarketReviewerRoles::APPEAL_DECIDER)) {
                $abilities[] = 'market:appeal-decide';
            }
            if ($this->reviewerRoles->has($user, MarketReviewerRoles::PROPOSAL_APPROVER)) {
                $abilities[] = 'market:proposal-decide';
            }
        }

        return response()->json([
            'user' => $this->publicUser($user),
            'token' => $user->createToken('terraverse-client', $abilities, now()->addDays(30))->plainTextToken,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['user' => $this->publicUser($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return response()->json(['message' => 'Bearer token required.'], 400);
        }

        $token->delete();

        return response()->json(status: 204);
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }
    }

    /** @param list<string> $allowed */
    private function rejectUnexpectedFields(Request $request, array $allowed): ?JsonResponse
    {
        if (array_diff(array_keys($request->all()), $allowed) !== []) {
            return response()->json(['message' => 'Unexpected request fields.'], 422);
        }

        return null;
    }

    /** @return array{id: int, name: string, email: string, wallet: array{starterTG: int, reservedTG: int, eligibleTG: int, totalTG: int}} */
    private function publicUser(User $user): array
    {
        $starterTG = $this->ledger->starterBalance($user);
        $reservedTG = $this->ledger->reservedStarterBalance($user);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'wallet' => ['starterTG' => $starterTG, 'reservedTG' => $reservedTG,
                'eligibleTG' => 0, 'totalTG' => $starterTG + $reservedTG],
        ];
    }
}
