@php
    $q = ['period' => $period->format('Y-m')];
    $t = $totals;
    $confirmed = collect($checklist)->where('tone', 'ok')->count();
    $files = count($checklist);
    $open = $files - $confirmed;
    $attnIcon = ['bad' => 'alert', 'warn' => 'alert', 'mute' => 'upload', 'info' => 'file', 'ok' => 'check'];
    $user = auth()->user();

    // Six-month chart of invoiced sales (viewBox 600 × 200, 24px padding).
    $tmax = max(1, ...array_column($trend, 'value'));
    $pts = collect($trend)->values()->map(fn ($m, $i) => [
        'x' => round(24 + $i * (552 / max(1, count($trend) - 1)), 1),
        'y' => round(176 - ($m['value'] / $tmax) * 140, 1),
    ] + $m);
    // Only months with invoices are plotted; a month with none keeps its label and nothing else.
    $plotted = $pts->filter(fn ($p) => $p['value'] > 0)->values();
    $hasTrend = $plotted->isNotEmpty();
    $line = $plotted->map(fn ($p) => $p['x'].','.$p['y'])->join(' ');
    $area = $hasTrend ? 'M'.$plotted->first()['x'].',176 L'.$plotted->map(fn ($p) => $p['x'].','.$p['y'])->join(' L').' L'.$plotted->last()['x'].',176 Z' : '';

    // The things an operator does every day, one click away.
    $quick = array_filter([
        $user->can('invoices.issue') ? ['New invoice', route('invoices.index', $q), 'receipt'] : null,
        $user->can('ledger.view') ? ['Record payment or claim', route('ledger.index', $q), 'cash'] : null,
        $user->can('stock.receive') ? ['Receive stock', route('inventory.index', $q).'#receive', 'box'] : null,
        $user->can('imports.upload') ? ['Upload a customer-wise file', route('imports.index', $q), 'upload'] : null,
    ]);
    $passing = array_filter([
        $files && $open === 0 ? 'All '.$files.' customer-wise files are in' : null,
        ! collect($actions)->contains('what', 'Invoices without a medical rep') ? 'Every invoice names a medical rep' : null,
        ! collect($actions)->contains('cta', 'Assign') ? 'Every distributor customer has a medical rep' : null,
        ! collect($actions)->contains('cta', 'Inventory') ? 'Every product has enough stock' : null,
    ]);
@endphp
<x-layouts.app title="Dashboard" description="{{ $period->format('F Y') }} at a glance: sales, money received, what is owed, stock and what still needs doing.">

    {{-- The month, and the everyday jobs one click away --}}
    <section class="hero" aria-labelledby="dash-h">
        <span class="hero-glow" aria-hidden="true"></span>
        <div class="relative flex flex-wrap items-end justify-between gap-6">
            <div class="flex min-w-0 max-w-[62ch] flex-1 flex-col gap-3">
                <span class="hero-eyebrow self-start"><x-icon name="checklist" :size="14" /> Working month · {{ $period->format('F Y') }} · {{ $closedMonth ? 'Closed' : 'Open' }}</span>
                <h1 id="dash-h" class="m-0 text-[26px] font-extrabold tracking-[-0.025em] sm:text-[32px]">{{ $period->format('F Y') }} at a glance</h1>
                <p class="hero-sub m-0">Your sales, money and stock this month, and what still needs doing.</p>
                @if ($quick)
                    <div class="mt-1 flex flex-wrap gap-2">
                        @foreach ($quick as $k => [$label, $url, $icon])
                            <a href="{{ $url }}" class="btn {{ $loop->first ? 'btn-light' : 'btn-ghost-dark' }}"><x-icon :name="$icon" :size="16" /> {{ $label }}</a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </section>

    {{-- Four numbers --}}
    <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <x-kpi icon="trend" tone="c2" label="Sales at trade price" :value="fmt_rs($t['value_tp'])" :delta="$deltas['value_tp']" :note="fmt_num($t['units']).' units invoiced'" />
        <x-kpi icon="cash" tone="c6" label="Payments received" :value="fmt_rs($money['received'])" note="this month" />
        <x-kpi icon="book" tone="c3" label="To collect" :value="fmt_rs($money['toCollect'])" note="owed at month end" />
        <x-kpi icon="box" tone="c1" label="Stock value at cost" :value="fmt_rs($stockValue)" note="month end" />
    </div>

    <div class="dash-grid">
        {{-- One month-end checklist: what is still open, what is done, and closing the month at the foot --}}
        <section class="card span-7" aria-labelledby="todo-h">
            <x-card-head id="todo-h" title="Month-end checklist" icon="checklist" tone="c5">
                <span class="chip {{ $actions ? 'chip-warn' : 'chip-ok' }}">{{ $actions ? count($actions).' open' : 'All done' }}</span>
            </x-card-head>
            @if ($actions)
                <ul class="m-0 flex list-none flex-col gap-2 p-0">
                    @foreach ($actions as $a)
                        @include('sales::_attention', ['a' => $a, 'icon' => $attnIcon])
                    @endforeach
                </ul>
            @endif
            @if ($passing)
                <ul class="m-0 flex list-none flex-col gap-2 p-0 {{ $actions ? 'border-t border-hair pt-3.5' : '' }}" aria-label="Done">
                    @foreach ($passing as $ok)
                        <li class="flex items-center gap-2.5 text-[13px] text-muted">
                            <span class="flex size-5 flex-none items-center justify-center rounded-full bg-ok-soft text-ok"><x-icon name="check" :size="13" /></span>{{ $ok }}
                        </li>
                    @endforeach
                </ul>
            @endif
            <div class="mt-auto border-t border-hair pt-3.5">
                <div id="month-lock" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl px-3.5 py-3 {{ $closedMonth ? 'bg-ok-soft text-ok' : 'bg-sunk' }}">
                    <span class="flex min-w-0 flex-col">
                        @if ($closedMonth)
                                <b>{{ $period->format('F Y') }} is closed</b>
                                <span class="text-[13px]">By {{ $closedMonth->closedBy?->name ?? 'someone no longer here' }} on {{ $closedMonth->closed_at->format('j M Y, g:i a') }}{{ $closedMonth->note ? ' · '.$closedMonth->note : '' }}. Its figures and payroll are locked.</span>
                        @else
                                <b>{{ $period->format('F Y') }} is open</b>
                                <span class="text-[13px] text-muted">Close it once every file is confirmed and invoices, payments and payroll are done. Nothing in a closed month can change until it is reopened.</span>
                        @endif
                    </span>
                    @if ($canClose)
                        @if ($closedMonth)
                                <a href="#reopen-form" data-drawer="#reopen-form" class="btn btn-sm">Reopen</a>
                        @else
                                <a href="#close-form" data-drawer="#close-form" class="btn btn-primary btn-sm">Close {{ $period->format('F') }}@if ($actions)<span class="rounded-full bg-surface/20 px-2 text-[12px]">{{ count($actions) }} open</span>@endif</a>
                        @endif
                    @endif
                </div>
                @if ($canClose)
                    @if ($closedMonth)
                        <section id="reopen-form" class="card" aria-labelledby="reopen-h" data-drawer-source data-drawer-size="narrow">
                                <h2 id="reopen-h" class="card-title">Reopen {{ $period->format('F Y') }}</h2>
                                <p class="m-0 text-muted">Imports, stock, invoices, payments and payroll for {{ $period->format('F Y') }} can be changed again, and payroll is worked out live until the month is closed again.</p>
                                <form method="post" action="{{ route('months.reopen', $period->format('Y-m')) }}" class="grid gap-4">
                                    @csrf
                                    <div class="flex flex-col gap-1.5">
                                        <label for="reopen-reason" class="label">Why it is being reopened</label>
                                        <input id="reopen-reason" name="reason" required maxlength="255" class="field" placeholder="e.g. Hamdan sent a corrected file">
                                    </div>
                                    <div class="flex gap-2"><button class="btn btn-primary" data-busy-label="Reopening…">Reopen month</button><button type="button" class="btn" data-drawer-close>Keep it closed</button></div>
                                </form>
                        </section>
                    @else
                        <section id="close-form" class="card" aria-labelledby="closem-h" data-drawer-source data-drawer-size="narrow">
                            <h2 id="closem-h" class="card-title">Close {{ $period->format('F Y') }}</h2>
                            @if ($actions)
                                {{-- Still open: each with a link to deal with it. Closing stays possible. --}}
                                <div class="flex flex-col gap-1.5">
                                    <p class="m-0 text-[13px] font-bold text-warn">{{ count($actions) }} {{ count($actions) === 1 ? 'item is' : 'items are' }} still open</p>
                                    <ul class="m-0 flex list-none flex-col gap-1.5 p-0">
                                        @foreach ($actions as $a)
                                            <li class="flex items-center justify-between gap-2 rounded-[12px] bg-sunk px-3 py-2 text-[13px]"><span class="min-w-0">{{ $a['what'] }}</span><a href="{{ $a['url'] }}" class="whitespace-nowrap font-bold">{{ $a['cta'] }}</a></li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            <p class="m-0 text-muted">Closing locks {{ $period->format('F') }}: {{ fmt_num($locks['invoices'] ?? 0) }} {{ str('invoice')->plural($locks['invoices'] ?? 0) }} and credit notes, {{ fmt_num($locks['payments'] ?? 0) }} {{ str('payment')->plural($locks['payments'] ?? 0) }} and claims, and payroll for {{ fmt_num($locks['payroll'] ?? 0) }} medical reps, kept exactly as it stands now. Files, stock received and rates starting in {{ $period->format('F') }} lock too. Reopening needs a reason.</p>
                            <form method="post" action="{{ route('months.close', $period->format('Y-m')) }}" class="grid gap-4">
                                @csrf
                                <div class="flex flex-col gap-1.5">
                                    <label for="close-note" class="label">Note (optional)</label>
                                    <input id="close-note" name="note" maxlength="255" class="field" placeholder="e.g. Checked with the accountant">
                                </div>
                                <div class="flex gap-2"><button class="btn btn-primary" data-busy-label="Closing…">Close {{ $period->format('F Y') }}</button><button type="button" class="btn" data-drawer-close>Cancel</button></div>
                            </form>
                        </section>
                    @endif
                @endif
            </div>
        </section>

        {{-- Sales trend --}}
        <section class="card span-5" aria-labelledby="trend-h">
            <x-card-head id="trend-h" title="Sales, last six months" icon="chart" tone="c2">From your invoices, at trade price</x-card-head>
            @if ($plotted->isEmpty())
                <div class="flex flex-1 flex-col items-start justify-center gap-1.5 py-6">
                    <b class="text-[16px]">No invoices yet</b>
                    <span class="text-[13px] text-muted">Sales show here month by month once invoices are issued, starting with {{ $period->format('F Y') }}.</span>
                </div>
            @elseif ($plotted->count() === 1)
                {{-- One month of history is a figure, not a chart --}}
                @php($only = $plotted->first())
                <div class="flex flex-1 flex-col items-start justify-center gap-1.5 py-6">
                    <span class="label">{{ \Carbon\CarbonImmutable::parse($only['month'].'-01')->format('F Y') }}</span>
                    <b class="num text-[30px] font-extrabold tracking-[-0.02em]">{{ fmt_rs($only['value']) }}</b>
                    <span class="text-[13px] text-muted">History starts {{ \Carbon\CarbonImmutable::parse($only['month'].'-01')->format('F Y') }}. The chart appears once there are two months of invoices.</span>
                </div>
            @else
            <figure class="m-0 flex flex-1 flex-col justify-end">
                <svg viewBox="0 0 600 206" class="trend-chart h-auto w-full" role="img" aria-label="Monthly sales at trade price: {{ collect($trend)->map(fn ($m) => $m['label'].' '.($m['value'] > 0 ? fmt_rs($m['value']) : 'no invoices'))->join(', ') }}">
                    <defs>
                        <linearGradient id="trend-fill" x1="0" x2="0" y1="0" y2="1">
                            <stop offset="0%" stop-color="var(--sky-c2)" stop-opacity="0.3"/>
                            <stop offset="100%" stop-color="var(--sky-c2)" stop-opacity="0"/>
                        </linearGradient>
                    </defs>
                    @foreach ([36, 82, 129, 176] as $gy)
                        <line x1="24" x2="576" y1="{{ $gy }}" y2="{{ $gy }}" stroke="var(--sky-hair)" stroke-width="1" @if ($gy !== 176) stroke-dasharray="4 5" @endif/>
                    @endforeach
                    @if ($hasTrend)
                        <path d="{{ $area }}" fill="url(#trend-fill)"/>
                        <polyline points="{{ $line }}" fill="none" stroke="var(--sky-c2)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                    @else
                        <text x="300" y="110" text-anchor="middle" font-size="14" font-weight="600" fill="var(--sky-muted)">No invoices in the last six months</text>
                    @endif
                    @foreach ($pts as $p)
                        @php($isNow = $p['month'] === $period->format('Y-m'))
                        <a href="{{ period_url($p['month']) }}" aria-label="Open {{ $p['label'] }}">
                            @if ($p['value'] > 0)
                                <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="{{ $isNow ? 7 : 5 }}" fill="{{ $isNow ? 'var(--sky-c2)' : 'var(--sky-surface)' }}" stroke="var(--sky-c2)" stroke-width="3"/>
                                <text x="{{ $p['x'] > 560 ? 590 : max(40, $p['x']) }}" y="{{ max(14, $p['y'] - 14) }}" text-anchor="{{ $p['x'] > 560 ? 'end' : 'middle' }}" font-size="12" font-family="Roboto Mono, monospace" fill="{{ $isNow ? 'var(--sky-ink)' : 'var(--sky-muted)' }}" font-weight="{{ $isNow ? 600 : 400 }}">{{ $isNow ? fmt_rs($p['value']) : fmt_num($p['value'] / 1000).'k' }}</text>
                            @endif
                            <text x="{{ $p['x'] }}" y="200" text-anchor="middle" font-size="12.5" font-weight="700" fill="{{ $isNow ? 'var(--sky-ink)' : 'var(--sky-muted)' }}" @if ($isNow) text-decoration="underline" @endif>{{ $p['label'] }}</text>
                        </a>
                    @endforeach
                </svg>
            </figure>
            @endif
            <p class="m-0 text-[13px] text-muted">Click a month to open it. More detail: <a href="{{ route('sales.index', $q) }}">Sales overview</a> · <a href="{{ route('reports.show', ['type' => 'sales'] + $q) }}">Reports</a> · <a href="{{ route('inventory.index', $q) }}">Inventory</a></p>
        </section>

    </div>
</x-layouts.app>
