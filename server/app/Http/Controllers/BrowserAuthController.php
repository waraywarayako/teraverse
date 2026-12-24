<?php

namespace App\Http\Controllers;

use App\Economy\MarketReviewerRoles;
use App\Economy\NpcSupplyService;
use App\Economy\OfflineProductionReport;
use App\Economy\PlayerRegistration;
use App\Economy\StarterPlotLease;
use App\Economy\StarterToolMaintenance;
use App\Economy\TerraGoldLedger;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use OverflowException;

class BrowserAuthController extends Controller
{
    public function __construct(
        private readonly PlayerRegistration $registration,
        private readonly TerraGoldLedger $ledger,
        private readonly MarketReviewerRoles $roles,
        private readonly NpcSupplyService $supply,
        private readonly WheatProductionService $production,
        private readonly StarterToolMaintenance $tools,
        private readonly OfflineProductionReport $offlineReport,
        private readonly StarterPlotLease $plots,
    ) {}

    public function index(Request $request): View
    {
        $this->ensureLocal();
        /** @var ?User $user */
        $user = $request->user('web');
        $this->denyRoleAdmin($user);

        $productId = $user === null ? null : DB::table('market_products')->where('code', 'wheat')->value('id');
        $inventory = $user === null ? null : DB::table('player_inventory')
            ->where('owner_user_id', $user->id)->where('product_id', $productId)->first();
        $seedProductId = $user === null ? null : DB::table('market_products')->where('code', 'wheat-seed')->value('id');
        $seedInventory = $user === null ? null : DB::table('player_inventory')
            ->where('owner_user_id', $user->id)->where('product_id', $seedProductId)->first();
        $jobs = $user === null ? [] : DB::table('production_jobs')
            ->where('owner_user_id', $user->id)->orderByDesc('id')->limit(10)->get()
            ->map(function (object $job): object {
                $job->canComplete = $job->status === 'pending'
                    && now('UTC')->gte(Carbon::parse($job->ready_at, 'UTC'));

                return $job;
            })->all();

        return view('play', [
            'user' => $user,
            'availableTG' => $user === null ? 0 : $this->ledger->starterBalance($user),
            'reservedTG' => $user === null ? 0 : $this->ledger->reservedStarterBalance($user),
            'wheatQuantity' => (int) ($inventory->quantity ?? 0),
            'ownedSeedQuantity' => (int) ($seedInventory->quantity ?? 0),
            'seedInventoryCapacity' => config('game.wheat_seed_inventory_capacity'),
            'supply' => $user === null ? null : $this->supply->wheat(),
            'wheatSeedSupply' => $user === null ? null : $this->supply->wheatSeeds(),
            'recipe' => $user === null ? null : $this->production->recipe(),
            'workers' => $user === null ? [] : DB::table('production_workers')
                ->where('owner_user_id', $user->id)->orderBy('starter_slot')->get()->all(),
            'equipmentBySlot' => $user === null ? [] : collect($this->tools->forPlayer($user))
                ->keyBy('starterSlot')->all(),
            'toolTerms' => $this->tools->terms(),
            'autoRepair' => $user !== null && $this->tools->autoRepairEnabled($user),
            'jobs' => $jobs,
            'walletEntries' => $user === null ? [] : $this->ledger->recentEntries($user),
            'offlineReport' => $user === null ? null : $this->offlineReport->unseen($user),
            'starterPlot' => $user === null ? null : $this->plots->forPlayer($user),
            'requestKey' => Str::random(20),
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $this->ensureLocal();
        abort_if(Auth::guard('web')->check(), 403);
        if (array_diff(array_keys($request->except('_token')), ['name', 'email', 'password', 'password_confirmation']) !== []) {
            return back()->withErrors(['register' => 'Unexpected request fields.']);
        }
        $this->normalizeEmail($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        try {
            $user = $this->registration->register(
                $validated['name'], $validated['email'], $validated['password'],
            );
        } catch (OverflowException) {
            return back()->withErrors(['register' => 'Registration is temporarily unavailable.']);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('play.index');
    }

    public function login(Request $request): RedirectResponse
    {
        $this->ensureLocal();
        abort_if(Auth::guard('web')->check(), 403);
        if (array_diff(array_keys($request->except('_token')), ['email', 'password']) !== []) {
            return back()->withErrors(['login' => 'Unexpected request fields.']);
        }
        $this->normalizeEmail($request);
        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc'],
            'password' => ['required', 'string'],
        ]);
        $user = User::where('email', $validated['email'])->first();
        if ($user === null || ! Hash::check($validated['password'], $user->password)
            || $this->roles->has($user, MarketReviewerRoles::ROLE_ADMIN)) {
            return back()->withErrors(['login' => 'Invalid credentials.']);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('play.index');
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->ensureLocal();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('play.index');
    }

    private function ensureLocal(): void
    {
        abort_unless(app()->environment('local', 'testing'), 404);
    }

    private function denyRoleAdmin(?User $user): void
    {
        if ($user !== null && $this->roles->has($user, MarketReviewerRoles::ROLE_ADMIN)) {
            abort(403);
        }
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }
    }
}
