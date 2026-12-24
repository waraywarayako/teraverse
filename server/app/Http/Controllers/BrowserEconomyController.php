<?php

namespace App\Http\Controllers;

use App\Economy\MarketReviewerRoles;
use App\Economy\NpcSupplyService;
use App\Economy\OfflineProductionReport;
use App\Economy\StarterPlotLease;
use App\Economy\StarterToolMaintenance;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class BrowserEconomyController extends Controller
{
    public function __construct(
        private readonly NpcSupplyService $supply,
        private readonly WheatProductionService $production,
        private readonly MarketReviewerRoles $roles,
        private readonly OfflineProductionReport $offlineReport,
        private readonly StarterPlotLease $plots,
        private readonly StarterToolMaintenance $tools,
    ) {}

    public function purchaseWheat(Request $request): RedirectResponse
    {
        return $this->purchaseSupply($request, false);
    }

    public function purchaseWheatSeeds(Request $request): RedirectResponse
    {
        return $this->purchaseSupply($request, true);
    }

    private function purchaseSupply(Request $request, bool $seeds): RedirectResponse
    {
        $user = $this->player($request);
        if (array_diff(array_keys($request->except('_token')), ['quantity', 'requestKey']) !== []) {
            return back()->withErrors(['action' => 'Unexpected request fields.']);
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
            return $this->knownFailure($exception, [
                'NPC wheat stock is exhausted.', 'NPC wheat seed stock is exhausted.',
                'Insufficient Terra Gold balance.', 'Supply request key was reused with different terms.',
                'Wheat inventory capacity exceeded.', 'Wheat seed inventory capacity exceeded.',
            ]);
        }

        return redirect()->route('play.index')->with('status',
            'Purchased '.$purchase->quantity.($seeds ? ' wheat seeds' : ' wheat')
                .' for '.$purchase->total_tg.' TG.');
    }

    public function startJob(Request $request): RedirectResponse
    {
        $user = $this->player($request);
        if (array_diff(array_keys($request->except('_token')), ['workerId', 'requestKey']) !== []) {
            return back()->withErrors(['action' => 'Unexpected request fields.']);
        }
        $validated = $request->validate([
            'workerId' => ['required', 'integer', 'min:1'],
            'requestKey' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,80}$/'],
        ]);
        try {
            $job = $this->production->start($user, $validated['workerId'], $validated['requestKey']);
        } catch (RuntimeException $exception) {
            return $this->knownFailure($exception, [
                'Worker not found for player.', 'Worker is already busy.',
                'Insufficient Terra Gold balance.', 'Production request key was reused with different terms.',
                'An active owned farmland lease is required.',
                'Farmland rent is overdue; renew the lease to start a job.',
                'A usable starter hand hoe is required for this worker.',
                'Hand hoe is worn out; repair it to start a job.',
                'NPC wheat seed stock is exhausted.',
            ]);
        }
        $repair = $this->tools->automaticRepairForJob((int) $job->id);

        return redirect()->route('play.index')->with('status',
            'Started wheat job #'.$job->id.'. Ready at '.$job->ready_at.' UTC.'.($repair === null ? ''
                : ' The worn hand hoe was repaired automatically with '.$repair->upkeep_spent_tg
                    .' TG of upkeep already set aside. No extra charge.'));
    }

    public function completeJob(Request $request, int $job): RedirectResponse
    {
        $user = $this->player($request);
        if ($request->except('_token') !== []) {
            return back()->withErrors(['action' => 'Unexpected request fields.']);
        }
        try {
            $completed = $this->production->complete($user, $job);
        } catch (RuntimeException $exception) {
            return $this->knownFailure($exception, [
                'Production job not found for player.', 'Production job is not ready.',
                'Wheat inventory capacity exceeded.',
            ]);
        }

        return redirect()->route('play.index')->with('status',
            'Completed wheat job #'.$completed->id.'.'.((int) $completed->wage_tg > 0
                ? ' Its worker earned '.$completed->wage_tg.' TG.' : ''));
    }

    public function acknowledgeReport(Request $request): RedirectResponse
    {
        $user = $this->player($request);
        if (array_diff(array_keys($request->except('_token')), ['jobIds']) !== []) {
            return back()->withErrors(['action' => 'Unexpected request fields.']);
        }
        $validated = $request->validate([
            'jobIds' => ['required', 'array', 'min:1', 'max:20'],
            'jobIds.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        try {
            $count = $this->offlineReport->acknowledge(
                $user, array_map('intval', $validated['jobIds']),
            );
        } catch (RuntimeException $exception) {
            return $this->knownFailure($exception, [
                'Invalid production report job selection.',
                'Completed production job not found for player.',
            ]);
        }

        return redirect()->route('play.index')->with('status',
            'Marked '.$count.' completed wheat jobs as seen.');
    }

    public function renewLease(Request $request): RedirectResponse
    {
        $user = $this->player($request);
        if (array_diff(array_keys($request->except('_token')), ['requestKey']) !== []) {
            return back()->withErrors(['action' => 'Unexpected request fields.']);
        }
        $validated = $request->validate([
            'requestKey' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,80}$/'],
        ]);
        try {
            $renewal = $this->plots->renew($user, $validated['requestKey']);
        } catch (RuntimeException $exception) {
            return $this->knownFailure($exception, [
                'Active starter lease not found.', 'Lease is already paid too far ahead.',
                'Insufficient Terra Gold balance.',
            ]);
        }

        return redirect()->route('play.index')->with('status',
            'Renewed starter land through '.$renewal->paid_until.' UTC for '.$renewal->amount_tg.' TG.');
    }

    public function repairTool(Request $request, int $equipment): RedirectResponse
    {
        $user = $this->player($request);
        if (array_diff(array_keys($request->except('_token')), ['requestKey']) !== []) {
            return back()->withErrors(['action' => 'Unexpected request fields.']);
        }
        $validated = $request->validate([
            'requestKey' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,80}$/'],
        ]);
        try {
            $repair = $this->tools->repair($user, $equipment, $validated['requestKey']);
        } catch (RuntimeException $exception) {
            return $this->knownFailure($exception, [
                'Tool not found for player.', 'Hand hoe is in use; wait for the wheat job to finish.',
                'This hand hoe cannot be repaired.', 'Hand hoe does not need repair.',
                'Repair request key was reused with a different tool.',
            ]);
        }

        return redirect()->route('play.index')->with('status',
            'Repaired hand hoe after '.$repair->wear_uses.' '.Str::plural('use', (int) $repair->wear_uses).' with '.$repair->upkeep_spent_tg
                .' TG of upkeep its jobs already paid. No new charge.');
    }

    public function updateAutoRepair(Request $request): RedirectResponse
    {
        $user = $this->player($request);
        if (array_diff(array_keys($request->except('_token')), ['autoRepair']) !== []) {
            return back()->withErrors(['action' => 'Unexpected request fields.']);
        }
        $request->validate(['autoRepair' => ['required', 'boolean']]);
        $enabled = $request->boolean('autoRepair');
        $this->tools->setAutoRepair($user, $enabled);

        return redirect()->route('play.index')->with('status', $enabled
            ? 'Automatic repair is on. A worn hand hoe is repaired when you start its next job.'
            : 'Automatic repair is off. A worn hand hoe waits for you to repair it.');
    }

    private function player(Request $request): User
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        /** @var ?User $user */
        $user = $request->user('web');
        abort_unless($user instanceof User, 401);
        abort_if($this->roles->has($user, MarketReviewerRoles::ROLE_ADMIN), 403);

        return $user;
    }

    /** @param list<string> $messages */
    private function knownFailure(RuntimeException $exception, array $messages): RedirectResponse
    {
        if (in_array($exception->getMessage(), $messages, true)) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        throw $exception;
    }
}
