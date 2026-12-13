@php
    $q = ['period' => $period->format('Y-m')];
    $t = $totals;
    $confirmed = collect($checklist)->where('tone', 'ok')->count();
    $files = count($checklist);
    $open = $files - $confirmed;
    $attnIcon = ['bad' => 'alert', 'warn' => 'alert', 'mute' => 'upload', 'info' => 'file', 'ok' => 'check'];
    $user = auth()->user();
    $dd = $distributorData;

    // Six-month chart of invoiced sales (viewBox 600 × 200, 24px padding).
    $tmax = max(1, ...array_column($trend, 'value'));
    $pts = collect($trend)->values()->map(fn ($m, $i) => [
        'x' => round(24 + $i * (552 / max(1, count($trend) - 1)), 1),
        'y' => round(176 - ($m['value'] / $tmax) * 140, 1),
    ] + $m);
    $line = $pts->map(fn ($p) => $p['x'].','.$p['y'])->join(' ');
    $area = 'M'.$pts->first()['x'].',176 L'.$pts->map(fn ($p) => $p['x'].','.$p['y'])->join(' L').' L'.$pts->last()['x'].',176 Z';
    $hasTrend = collect($trend)->sum('value') > 0;

    // The things an operator does every day, one click away.
    $quick = array_filter([
        $user->can('invoices.issue') ? ['New invoice', route('invoices.index', $q), 'receipt'] : null,
        $user->can('ledger.view') ? ['Record a payment', route('ledger.index', $q), 'cash'] : null,
        $user->can('stock.receive') ? ['Receive stock', route('inventory.index', $q).'#receive', 'box'] : null,
        $user->can('imports.upload') ? ['Upload a customer-wise file', route('imports.index', $q), 'upload'] : null,
    ]);
    $passing = array_filter([
        $files && $open === 0 ? 'Every distributor’s file is in' : null,
        ! collect($actions)->contains('what', 'Invoices without a medical rep') ? 'Every invoice names a medical rep' : null,
        ! collect($actions)->contains('cta', 'Inventory') ? 'Every product has enough stock' : null,
    ]);
@endphp
<x-layouts.app title="Dashboard" description="{{ $period->format('F Y') }} at a glance: sales, money received, what is owed, stock and what still needs doing.">

    {{-- The month, and the everyday jobs one click away --}}
    <section class="hero" aria-labelledby="dash-h">
        <span class="hero-glow" aria-hidden="true"></span>
        <div class="relative flex flex-wrap items-end justify-between gap-6">
            <div class="flex min-w-0 max-w-[62ch] flex-1 flex-col gap-3">
                <span class="hero-eyebrow self-start"><x-icon name="checklist" :size="14" /> {{ $period->format('F Y') }}</span>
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
            <form method="get" class="flex flex-col gap-1" aria-label="Choose the month">
                <label for="d-period" class="text-[12px] font-bold text-[#c3cbe0]">Month</label>
                <input id="d-period" name="period" type="month" value="{{ $period->format('Y-m') }}" class="field min-h-10 w-auto py-1.5" data-autosubmit>
                <noscript><button class="btn btn-sm">Show</button></noscript>
            </form>
        </div>
    </section>

    {{-- Four numbers --}}
    <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <x-kpi icon="trend" tone="c2" label="Sales this month" :value="fmt_rs($t['value_tp'])" :delta="$deltas['value_tp']" :note="fmt_num($t['units']).' units invoiced'" />
        <x-kpi icon="cash" tone="c6" label="Payments received" :value="fmt_rs($money['received'])" note="this month" />
        <x-kpi icon="book" tone="c3" label="Still to collect" :value="fmt_rs($money['toCollect'])" note="owed at month end" />
        <x-kpi icon="box" tone="c1" label="Stock value" :value="fmt_rs($stockValue)" note="at cost, month end" />
    </div>

    <div class="dash-grid">
        {{-- What to do --}}
        <section class="card span-7" aria-labelledby="todo-h">
            <x-card-head id="todo-h" title="To do" icon="bell" tone="c5">
                @if ($actions)<span class="chip chip-warn">{{ count($actions) }}</span>@endif
            </x-card-head>
            @if ($actions)
                <ul class="m-0 flex list-none flex-col gap-2 p-0">
                    @foreach ($actions as $a)
                        @include('sales::_attention', ['a' => $a, 'icon' => $attnIcon])
                    @endforeach
                </ul>
            @else
                <div class="flex items-center gap-3 rounded-2xl bg-ok-soft px-4 py-3.5 font-semibold text-ok">
                    <span class="flex size-9 flex-none items-center justify-center rounded-full bg-ok text-surface"><x-icon name="check" /></span>
                    Nothing to do. Everything for {{ $period->format('F') }} is in order.
                </div>
            @endif
            @if ($actions && $passing)
                <ul class="m-0 flex list-none flex-col gap-2 border-t border-hair p-0 pt-3.5" aria-label="Already done">
                    @foreach ($passing as $ok)
                        <li class="flex items-center gap-2.5 text-[13px] text-muted">
                            <span class="flex size-5 flex-none items-center justify-center rounded-full bg-ok-soft text-ok"><x-icon name="check" :size="13" /></span>{{ $ok }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Closing the month --}}
        <section class="card span-5" aria-labelledby="close-h">
            <x-card-head id="close-h" title="Month end" icon="checklist" tone="c6" />
            <div id="month-lock" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl px-3.5 py-3 {{ $closedMonth ? 'bg-ok-soft text-ok' : 'bg-sunk' }}">
                <span class="flex min-w-0 flex-col">
                    @if ($closedMonth)
                        <b>{{ $period->format('F Y') }} is closed</b>
                        <span class="text-[12px]">By {{ $closedMonth->closedBy?->name ?? 'someone no longer here' }} on {{ $closedMonth->closed_at->format('j M Y, g:i a') }}{{ $closedMonth->note ? ' · '.$closedMonth->note : '' }}. Its figures and payroll are locked.</span>
                    @else
                        <b>{{ $period->format('F Y') }} is open</b>
                        <span class="text-[12px] text-muted">Close it once every file is confirmed and invoices, payments and payroll are done. Nothing in a closed month can change until it is reopened.</span>
                    @endif
                </span>
                @if ($canClose)
                    @if ($closedMonth)
                        <a href="#reopen-form" data-drawer="#reopen-form" class="btn btn-sm">Reopen</a>
                    @else
                        <a href="#close-form" data-drawer="#close-form" class="btn btn-primary btn-sm">Close {{ $period->format('F') }}</a>
                    @endif
                @endif
            </div>
            @if ($canClose)
                @if ($closedMonth)
                    <section id="reopen-form" class="card" aria-labelledby="reopen-h" data-drawer-source>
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
                    <section id="close-form" class="card" aria-labelledby="closem-h" data-drawer-source>
                        <h2 id="closem-h" class="card-title">Close {{ $period->format('F Y') }}</h2>
                        <p class="m-0 text-muted">Once closed, nobody can confirm, revert or correct its files, post or revert stock received in it, issue or cancel its invoices, record or remove its payments, adjust its payroll or change rates starting in it. Payroll is kept exactly as it stands now.</p>
                        @if ($open > 0)
                            <p class="m-0 rounded-[12px] bg-warn-soft px-3.5 py-2.5 text-[13px] text-warn" role="note">{{ $open }} of {{ $files }} {{ str('distributor')->plural($files) }} still need attention. Their files can’t be confirmed after closing until the month is reopened.</p>
                        @endif
                        <form method="post" action="{{ route('months.close', $period->format('Y-m')) }}" class="grid gap-4">
                            @csrf
                            <div class="flex flex-col gap-1.5">
                                <label for="close-note" class="label">Note (optional)</label>
                                <input id="close-note" name="note" maxlength="255" class="field" placeholder="e.g. Checked with the accountant">
                            </div>
                            <div class="flex gap-2"><button class="btn btn-primary" data-busy-label="Closing…">Close month</button><button type="button" class="btn" data-drawer-close>Not yet</button></div>
                        </form>
                    </section>
                @endif
            @endif
            <ul class="m-0 flex list-none flex-col gap-2 p-0 text-[14px]">
                <li class="flex items-center justify-between gap-3">
                    <span>Customer-wise files received</span>
                    <a href="{{ route('imports.index', $q) }}" class="num font-bold {{ $open ? 'text-warn' : 'text-ok' }}">{{ $confirmed }} of {{ $files }}</a>
                </li>
                <li class="flex items-center justify-between gap-3">
                    <span>Invoiced this month</span>
                    <a href="{{ $user->can('invoices.view') ? route('invoices.index', $q) : '#' }}" class="num font-bold text-ink">{{ fmt_num($money['invoices']) }} {{ str('invoice')->plural($money['invoices']) }}</a>
                </li>
                @if ($money['payroll'] !== null)
                    <li class="flex items-center justify-between gap-3">
                        <span>MR payroll (incl. incentive {{ fmt_rs($t['incentive']) }})</span>
                        <a href="{{ route('payroll.index', $q) }}" class="num font-bold text-ink">{{ fmt_rs($money['payroll']) }}</a>
                    </li>
                @endif
            </ul>
        </section>

        {{-- Sales trend --}}
        <section class="card span-7" aria-labelledby="trend-h">
            <x-card-head id="trend-h" title="Sales, last six months" icon="chart" tone="c2">From your invoices, at Ex-FP</x-card-head>
            <figure class="m-0 flex flex-1 flex-col justify-end">
                <svg viewBox="0 0 600 206" class="trend-chart h-auto w-full" role="img" aria-label="Monthly sales at Ex-FP: {{ collect($trend)->map(fn ($m) => $m['label'].' '.fmt_rs($m['value']))->join(', ') }}">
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
                            @if ($hasTrend)
                                <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="{{ $isNow ? 7 : 5 }}" fill="{{ $isNow ? 'var(--sky-c2)' : 'var(--sky-surface)' }}" stroke="var(--sky-c2)" stroke-width="3"/>
                                <text x="{{ $p['x'] }}" y="{{ max(14, $p['y'] - 14) }}" text-anchor="middle" font-size="12" font-family="Roboto Mono, monospace" fill="{{ $isNow ? 'var(--sky-ink)' : 'var(--sky-muted)' }}" font-weight="{{ $isNow ? 600 : 400 }}">{{ $p['value'] > 0 ? fmt_num($p['value'] / 1000).'k' : '–' }}</text>
                            @endif
                            <text x="{{ $p['x'] }}" y="200" text-anchor="middle" font-size="12.5" font-weight="700" fill="{{ $isNow ? 'var(--sky-ink)' : 'var(--sky-muted)' }}" @if ($isNow) text-decoration="underline" @endif>{{ $p['label'] }}</text>
                        </a>
                    @endforeach
                </svg>
            </figure>
            <p class="m-0 text-[12px] text-muted">Click a month to open it. More detail: <a href="{{ route('sales.index', $q) }}">Sales overview</a> · <a href="{{ route('reports.show', ['type' => 'sales'] + $q) }}">Reports</a> · <a href="{{ route('inventory.index', $q) }}">Inventory</a></p>
        </section>

        {{-- The distributors' files, in brief --}}
        <section class="card span-5" aria-labelledby="dd-h">
            <x-card-head id="dd-h" title="Distributor data" icon="people" tone="c4">From their customer-wise files</x-card-head>
            <dl class="m-0 grid grid-cols-2 gap-2.5">
                @foreach ([
                    ['Files received', $confirmed.' of '.$files, route('imports.index', $q)],
                    ['They sold on', fmt_rs($dd['soldOn']), route('sales.index', $q)],
                    ['Their customers', fmt_num($dd['customers']), route('customer-wise.index', $q)],
                    ['Still need an MR', fmt_num($dd['needRep']), route('customers.index', ['status' => 'needs_rep'] + $q)],
                ] as [$label, $value, $url])
                    <div class="flex min-w-0 flex-col gap-1 rounded-2xl bg-sunk px-3.5 py-3">
                        <dt class="text-[12px] font-bold text-muted">{{ $label }}</dt>
                        <dd class="m-0 truncate text-[18px] font-extrabold tracking-[-0.02em] tabular-nums"><a href="{{ $url }}" class="text-ink no-underline hover:underline">{{ $value }}</a></dd>
                    </div>
                @endforeach
            </dl>
            <p class="m-0 text-[12px] text-muted">For checking only: these figures never change your stock, ledger or incentive.</p>
        </section>
    </div>
</x-layouts.app>
