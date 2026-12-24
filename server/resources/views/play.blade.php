<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TerraVerse local play test</title>
    <style>
        :root { color-scheme: light; font: 16px/1.5 system-ui, sans-serif; background: #f3f5ef; color: #172a24; }
        body { max-width: 980px; margin: 0 auto; padding: 2rem 1rem; }
        h1, h2 { line-height: 1.2; }
        .panel { background: white; border: 1px solid #cad6ce; border-radius: 12px; padding: 1.25rem; margin: 1rem 0; }
        .forms { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem; }
        label { display: block; margin: .75rem 0; font-weight: 600; }
        input { display: block; box-sizing: border-box; width: 100%; font: inherit; padding: .55rem; border: 1px solid #879e92; border-radius: 6px; }
        button { font: inherit; font-weight: 700; color: white; background: #235e45; border: 0; border-radius: 6px; padding: .6rem 1rem; cursor: pointer; }
        button:focus-visible, input:focus-visible { outline: 3px solid #d49b25; outline-offset: 2px; }
        .error { border: 1px solid #a93432; background: #fff0ef; padding: .75rem; border-radius: 6px; }
        .success { border: 1px solid #40815f; background: #e8f8ed; padding: .75rem; border-radius: 6px; }
        .muted { color: #465c52; }
        .row { padding: .7rem 0; border-top: 1px solid #e1e9e3; }
        .world { background: #193b35; color: #f5f5db; }
        .world h2 { margin-top: 0; }
        .world canvas { display: block; width: 100%; height: auto; max-width: 840px; margin: auto; border: 2px solid #8cb097; border-radius: 8px; background: #a8c482; image-rendering: pixelated; }
        .world canvas:focus-visible { outline: 3px solid #f0d997; outline-offset: 3px; }
        .world .muted { color: #d2e4d3; }
        .world-key { display: flex; flex-wrap: wrap; gap: .5rem 1rem; padding-top: .8rem; }
        .world-key span::before { content: ''; display: inline-block; width: .8rem; height: .8rem; margin-right: .4rem; vertical-align: -.05rem; background: var(--key-color); border: 1px solid #d8e8c9; }
        .world button { color: #183b35; background: #f0d997; margin-bottom: .75rem; }
        .world-pan { display: flex; flex-wrap: wrap; gap: .4rem; }
        .world-pan[hidden] { display: none; }
        .world-pan button:disabled { opacity: .45; cursor: not-allowed; }
    </style>
</head>
<body>
    <main>
        <h1>TerraVerse local play test</h1>
        <p class="muted">This is a local account and economy test page. It uses a server session and CSRF-protected forms. No cash payment or withdrawal is available.</p>

        @if ($errors->any())
            <div class="error" role="alert">
                <strong>Could not complete the request.</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (session('status'))
            <p class="success" role="status">{{ session('status') }}</p>
        @endif

        @if ($user === null)
            <div class="forms">
                <section class="panel" aria-labelledby="register-heading">
                    <h2 id="register-heading">Create a test account</h2>
                    <form method="post" action="{{ route('play.register') }}">
                        @csrf
                        <label>Name <input name="name" value="{{ old('name') }}" maxlength="80" autocomplete="name" required></label>
                        <label>Email <input name="email" type="email" value="{{ old('email') }}" autocomplete="email" required></label>
                        <label>Password <input name="password" type="password" minlength="12" autocomplete="new-password" required></label>
                        <label>Confirm password <input name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required></label>
                        <button type="submit">Register</button>
                    </form>
                </section>
                <section class="panel" aria-labelledby="login-heading">
                    <h2 id="login-heading">Sign in</h2>
                    <form method="post" action="{{ route('play.login') }}">
                        @csrf
                        <label>Email <input name="email" type="email" autocomplete="email" required></label>
                        <label>Password <input name="password" type="password" autocomplete="current-password" required></label>
                        <button type="submit">Sign in</button>
                    </form>
                </section>
            </div>
        @else
            <section class="panel">
                <h2>Welcome, {{ $user->name }}</h2>
                <p>Available starter TG: <strong>{{ number_format($availableTG) }}</strong></p>
                <p>Reserved starter TG: <strong>{{ number_format($reservedTG) }}</strong></p>
                <p>Reward-eligible TG: <strong>0</strong></p>
                <p>Wheat in inventory: <strong>{{ number_format($wheatQuantity) }}</strong></p>
                <p>Owned wheat seeds: <strong>{{ number_format($ownedSeedQuantity) }}</strong></p>
                @if ($starterPlot !== null)
                    <p>Starter plot: <strong>{{ $starterPlot['terrain'] }}</strong> in {{ $starterPlot['territory'] }} at ({{ $starterPlot['x'] }}, {{ $starterPlot['y'] }}). Initial rent-free period through {{ $starterPlot['freeRentUntilUtc'] }} UTC.</p>
                    <p>Land rent paid through <strong>{{ $starterPlot['rentPaidUntilUtc'] }} UTC</strong>. Standing: <strong>{{ $starterPlot['rentStanding'] }}</strong>. Renewal costs {{ $starterPlot['rentTerms']['costTG'] }} test TG for {{ $starterPlot['rentTerms']['days'] }} days. After {{ $starterPlot['rentTerms']['graceDays'] }} days of grace, new wheat jobs pause until renewal. Rent is never charged automatically.</p>
                    @if ($starterPlot['canRenew'])
                        <form method="post" action="{{ route('play.land.renew') }}">
                            @csrf
                            <input type="hidden" name="requestKey" value="{{ $requestKey }}">
                            <button type="submit">Renew land for {{ $starterPlot['rentTerms']['costTG'] }} TG</button>
                        </form>
                    @else
                        <p class="muted">Land is already paid as far ahead as the current renewal limit allows.</p>
                    @endif
                @endif
                <form method="post" action="{{ route('play.logout') }}">
                    @csrf
                    <button type="submit">Sign out</button>
                </form>
            </section>

            @if ($starterPlot !== null)
                <section class="panel world" aria-labelledby="world-heading">
                    <h2 id="world-heading">Your starter territory</h2>
                    <p class="muted">Your farm and workers below reflect saved game state. Their motion illustrates the current server-timed job; the server alone settles wheat and TG. Select a tile for details; use the pan buttons or canvas arrow keys in nearby-land view.</p>
                    <button id="world-zoom" type="button" aria-pressed="false">Zoom into farm</button>
                    <div id="world-pan" class="world-pan" aria-label="Move the map" hidden>
                        <button type="button" data-pan-x="0" data-pan-y="-1">Pan north</button>
                        <button type="button" data-pan-x="-1" data-pan-y="0">Pan west</button>
                        <button type="button" data-pan-x="1" data-pan-y="0">Pan east</button>
                        <button type="button" data-pan-x="0" data-pan-y="1">Pan south</button>
                    </div>
                    <canvas id="play-world" width="840" height="560" data-state-url="{{ route('play.world') }}" tabindex="0" role="img" aria-label="Top-down view of your starter farmland and workers. Select a tile for details.">Your browser does not support the 2D map canvas.</canvas>
                    <p id="plot-details" class="muted" role="status">Select a tile for details.</p>
                    <div class="world-key" aria-label="Map legend">
                        <span style="--key-color:#d9b76a">Your leased farm</span>
                        <span style="--key-color:#89b77a">Other leased plots</span>
                        <span style="--key-color:#aacb91">Decorative ground</span>
                    </div>
                    <p id="world-status" class="muted" role="status">Loading workers from the server…</p>
                </section>
            @endif

            <div class="forms">
                <section class="panel" aria-labelledby="supply-heading">
                    <h2 id="supply-heading">Buy wheat from the finite depot</h2>
                    <p>{{ number_format($supply['availableQuantity']) }} wheat available at {{ $supply['unitPriceTG'] }} TG each.</p>
                    @if ($supply['availableQuantity'] > 0)
                        <form method="post" action="{{ route('play.supply.purchase') }}">
                            @csrf
                            <input type="hidden" name="requestKey" value="{{ $requestKey }}">
                            <label>Quantity <input name="quantity" type="number" min="1" max="{{ min(1000, $supply['availableQuantity']) }}" value="1" required></label>
                            <button type="submit">Buy wheat</button>
                        </form>
                    @else
                        <p>The depot is out of wheat.</p>
                    @endif
                </section>
                <section class="panel" aria-labelledby="seed-supply-heading">
                    <h2 id="seed-supply-heading">Buy wheat seeds</h2>
                    <p>{{ number_format($wheatSeedSupply['availableQuantity']) }} seeds in the finite depot at {{ $wheatSeedSupply['unitPriceTG'] }} TG each. You own {{ number_format($ownedSeedQuantity) }} / {{ number_format($seedInventoryCapacity) }}.</p>
                    @if ($wheatSeedSupply['availableQuantity'] > 0 && $ownedSeedQuantity < $seedInventoryCapacity)
                        <form method="post" action="{{ route('play.supply.seeds.purchase') }}">
                            @csrf
                            <input type="hidden" name="requestKey" value="{{ $requestKey }}">
                            <label>Quantity <input name="quantity" type="number" min="1" max="{{ min(1000, $wheatSeedSupply['availableQuantity'], $seedInventoryCapacity - $ownedSeedQuantity) }}" value="1" required></label>
                            <button type="submit">Buy wheat seeds</button>
                        </form>
                    @endif
                </section>
                <section class="panel" aria-labelledby="workers-heading">
                    <h2 id="workers-heading">Grow wheat</h2>
                    <p>One job consumes {{ $recipe['inputQuantity'] }} wheat seed. It costs {{ $recipe['ownedStartCostTG'] }} TG when you own the seed, or {{ $recipe['costTG'] }} TG when the server draws from the depot. The seed costs {{ $recipe['inputCostTG'] }} TG when purchased. Output: {{ $recipe['outputQuantity'] }} wheat after {{ $recipe['durationMinutes'] }} minutes.</p>
                    <p>The {{ $recipe['ownedStartCostTG'] }} TG operations charge is split into {{ $recipe['toolUpkeepCostTG'] }} TG hand-hoe upkeep, {{ $recipe['laborCostTG'] }} TG worker labor and {{ $recipe['generalOperationsCostTG'] }} TG general operations (rules {{ $recipe['expenseRulesVersion'] }}). These are provisional simulated allocations, not measured costs.</p>
                    <p>When a job finishes, its labor share is credited to the worker who did it. Wages are a record for now: workers do not spend them, and you pay nothing extra.</p>
                    <p>A hand hoe wears out after {{ $toolTerms['durabilityUses'] }} jobs and then needs a repair before its next job. Repairs are paid from the upkeep that hoe's jobs already set aside, so there is no extra charge.</p>
                    <form method="post" action="{{ route('play.production.auto-repair') }}">
                        @csrf
                        <p>Automatic repair: <strong>{{ $autoRepair ? 'on' : 'off' }}</strong>. When on, starting a job with a worn hoe repairs it first from that set-aside upkeep. You still start each job yourself.</p>
                        <input type="hidden" name="autoRepair" value="{{ $autoRepair ? 0 : 1 }}">
                        <button type="submit">Turn automatic repair {{ $autoRepair ? 'off' : 'on' }}</button>
                    </form>
                    <p>{{ number_format($wheatSeedSupply['availableQuantity']) }} wheat seed units remain in the depot. New jobs pause only when you have no seeds and the depot is empty.</p>
                    @foreach ($workers as $worker)
                        @php($tool = $equipmentBySlot[$worker->starter_slot] ?? null)
                        <div class="row">
                            <strong>Worker {{ $worker->starter_slot }}</strong> — {{ $worker->state }}; wages earned: {{ number_format($worker->wages_earned_tg) }} TG; hand hoe: {{ $tool['state'] ?? 'missing' }}@if ($tool !== null), used {{ number_format($tool['useCount']) }} {{ $tool['useCount'] === 1 ? 'time' : 'times' }}; {{ $tool['remainingUses'] }} of {{ $toolTerms['durabilityUses'] }} jobs left before repair; {{ $tool['upkeepFundTG'] }} TG upkeep set aside.@endif
                            @if ($worker->state === 'idle' && ($tool['code'] ?? null) === 'hand-hoe' && ($tool['state'] === 'usable' || ($autoRepair && $tool['state'] === 'worn')) && ($ownedSeedQuantity >= $recipe['inputQuantity'] || $wheatSeedSupply['availableQuantity'] >= $recipe['inputQuantity']))
                                <form method="post" action="{{ route('play.production.start') }}">
                                    @csrf
                                    <input type="hidden" name="workerId" value="{{ $worker->id }}">
                                    <input type="hidden" name="requestKey" value="{{ $requestKey }}">
                                    <button type="submit">Start wheat job</button>
                                </form>
                            @endif
                            @if ($tool !== null && $tool['canRepair'])
                                <form method="post" action="{{ route('play.production.repair', $tool['id']) }}">
                                    @csrf
                                    <input type="hidden" name="requestKey" value="{{ $requestKey }}">
                                    <button type="submit">Repair hand hoe (no extra charge)</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </section>
            </div>
            <section class="panel" aria-labelledby="jobs-heading">
                <h2 id="jobs-heading">Recent wheat jobs</h2>
                @forelse ($jobs as $job)
                    <div class="row">
                        <strong>Job #{{ $job->id }}</strong> — {{ $job->status }}; ready {{ $job->ready_at }} UTC; seed used: {{ $job->input_quantity ?? 'legacy' }} ({{ $job->input_source ?? 'legacy' }}).@if ($job->expense_rules_version !== null) Charged {{ $job->cost_tg }} TG, including {{ $job->tool_upkeep_cost_tg }} TG tool upkeep and {{ $job->labor_cost_tg }} TG labor.@endif @if ($job->wage_tg > 0) Worker paid {{ $job->wage_tg }} TG.@endif
                        @if ($job->canComplete)
                            <form method="post" action="{{ route('play.production.complete', $job->id) }}">
                                @csrf
                                <button type="submit">Collect wheat</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p>No wheat jobs yet.</p>
                @endforelse
                <p class="muted">Refresh this page to see completed jobs. Due jobs can also settle while the local Laravel schedule runner is active.</p>
            </section>
            @if (count($offlineReport['jobs']) > 0)
                <section class="panel" aria-labelledby="offline-heading">
                    <h2 id="offline-heading">New production completions</h2>
                    <p>{{ number_format($offlineReport['totalOutputQuantity']) }} wheat completed in the {{ count($offlineReport['jobs']) }} jobs shown below.</p>
                    <form method="post" action="{{ route('play.offline-report.acknowledge') }}">
                        @csrf
                        @foreach ($offlineReport['jobs'] as $completedJob)
                            <div class="row">
                                Job #{{ $completedJob['id'] }}: +{{ number_format($completedJob['outputQuantity']) }} wheat
                                <span class="muted">({{ $completedJob['completedAt'] }} UTC)</span>
                                <input type="hidden" name="jobIds[]" value="{{ $completedJob['id'] }}">
                            </div>
                        @endforeach
                        @if ($offlineReport['hasMore'])
                            <p class="muted">More completed jobs will appear after these are marked seen.</p>
                        @endif
                        <button type="submit">Mark these completions seen</button>
                    </form>
                </section>
            @endif
            <section class="panel" aria-labelledby="activity-heading">
                <h2 id="activity-heading">Recent wallet activity</h2>
                @forelse ($walletEntries as $entry)
                    <div class="row">
                        <strong>{{ $entry['deltaTG'] > 0 ? '+' : '' }}{{ number_format($entry['deltaTG']) }} TG</strong>
                        — {{ str_replace('-', ' ', $entry['reason']) }}
                        <span class="muted">({{ $entry['postedAt'] }} UTC)</span>
                    </div>
                @empty
                    <p>No wallet postings yet.</p>
                @endforelse
            </section>
        @endif
    </main>
    @if ($user !== null && $starterPlot !== null)
        <script type="module" src="{{ asset('play-world.js') }}"></script>
    @endif
</body>
</html>
