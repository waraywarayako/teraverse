<?php

namespace App\Http\Controllers;

use App\Economy\MarketReviewerRoles;
use App\Economy\NpcSupplyService;
use App\Economy\OfflineProductionReport;
use App\Economy\WheatProductionService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class BrowserEconomyController extends Controller
{
    public function __construct(
        private readonly NpcSupplyService $supply,
        private readonly WheatProductionService $production,
        private readonly MarketReviewerRoles $roles,
        private readonly OfflineProductionReport $offlineReport,
    ) {}

    public function purchaseWheat(Request $request): RedirectResponse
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
            $purchase = $this->supply->purchaseWheat($user, $validated['quantity'], $validated['requestKey']);
        } catch (RuntimeException $exception) {
            return $this->knownFailure($exception, [
                'NPC wheat stock is exhausted.', 'Insufficient Terra Gold balance.',
                'Supply request key was reused with different terms.', 'Wheat inventory capacity exceeded.',
            ]);
        }

        return redirect()->route('play.index')->with('status',
            'Purchased '.$purchase->quantity.' wheat for '.$purchase->total_tg.' TG.');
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
            ]);
        }

        return redirect()->route('play.index')->with('status',
            'Started wheat job #'.$job->id.'. Ready at '.$job->ready_at.' UTC.');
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
            'Completed wheat job #'.$completed->id.'.');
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
