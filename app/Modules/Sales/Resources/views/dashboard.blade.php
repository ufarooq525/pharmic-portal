@php
    $q = ['period' => $period->format('Y-m')];
    $t = $totals;
    $confirmed = collect($checklist)->where('tone', 'ok')->count();
    $files = count($checklist);
    $margin = $t['value_exfp'] > 0 ? $t['gross_profit'] / $t['value_exfp'] * 100 : 0;
    $levels = ['out' => ['Out of stock', 'bad'], 'low' => ['Reorder', 'warn'], 'ok' => ['OK', 'ok']];
    $palette = ['var(--sky-c1)', 'var(--sky-c2)', 'var(--sky-c3)', 'var(--sky-c4)', 'var(--sky-c5)', 'var(--sky-c6)', 'var(--sky-c7)'];
    $attnIcon = ['bad' => 'alert', 'warn' => 'alert', 'mute' => 'upload', 'info' => 'file', 'ok' => 'check'];

    // Six-month area chart (viewBox 600 × 200, 24px padding).
    $tmax = max(1, ...array_column($trend, 'value'));
    $pts = collect($trend)->values()->map(fn ($m, $i) => [
        'x' => round(24 + $i * (552 / max(1, count($trend) - 1)), 1),
        'y' => round(176 - ($m['value'] / $tmax) * 140, 1),
    ] + $m);
    $line = $pts->map(fn ($p) => $p['x'].','.$p['y'])->join(' ');
    $area = 'M'.$pts->first()['x'].',176 L'.$pts->map(fn ($p) => $p['x'].','.$p['y'])->join(' L').' L'.$pts->last()['x'].',176 Z';
    $hasTrend = collect($trend)->sum('value') > 0;

    $open = $files - $confirmed;
    $distMax = max(1, ...array_map(fn ($d) => (float) $d['value'], $byDistributor ?: [['value' => 1]]));
    $filtered = array_filter($filters);
    $user = auth()->user();
    $canUpload = $user->can('imports.view') && $user->can('imports.upload');
    $initials = fn (string $name) => collect(preg_split('/\s+/', trim($name)))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    $productMax = max(1, ...array_map(fn ($i) => (float) $i['value'], $byProduct ?: [['value' => 1]]));
    $noSales = 'No confirmed sales for '.$period->format('F').($filtered ? ' with these filters' : '').' yet';
    $noSalesHint = 'Confirm a distributor file or issue a direct customer invoice to see sales.';
    $upload = $canUpload && ! $filtered ? ['Upload a file', route('imports.index', $q)] : [null, null];
    $shownActions = 3;
    // A month with no confirmed sales: one message instead of four empty cards.
    $noSalesMonth = ! $byDistributor && ! $byProduct && ! $topCustomers && ! $byRep['rows'];
    $title = match (true) {
        $home => 'Home',
        $board => 'Work board',
        request()->routeIs('workspace.sales') => 'Sales overview',
        default => 'Month end',
    };
@endphp
<x-layouts.app :title="$title">
    @if ($board)
        @include('sales::_board')
    @elseif (request()->routeIs('workspace.close'))
        <x-page-header title="Month end" :sub="'Check your work for '.$period->format('F Y').' before closing.'">
            <a href="{{ route('workspace.board', $q) }}" class="btn">Open work board</a>
        </x-page-header>
        @include('sales::_month-end')
    @elseif (! $home)
        <x-page-header title="Sales overview" :sub="$period->format('F Y').' · Sales, products and medical reps'">
            <a href="{{ route('reports.show', $q) }}" class="btn">All reports <x-icon name="arrow" /></a>
        </x-page-header>
        @include('sales::_overview')
    @else
    @php
        $tasks = array_filter([
            $user->can('invoices.view') && $user->can('invoices.issue')
                ? ['receipt', 'Create an invoice', 'Sell or return goods', route('invoices.index', $q + ['new' => 1])] : null,
            $user->can('ledger.view')
                ? ['wallet', 'Check balances', $user->can('ledger.record') ? 'Record a payment' : 'See who owes you money', route('ledger.index', $q)] : null,
            $user->can('stock.view')
                ? ['warehouse', 'Check stock', $user->can('stock.receive') ? 'Receive a delivery' : 'See what needs ordering', route('inventory.index', $q)] : null,
            $user->can('imports.view')
                ? ['upload', 'Distributor files', $canUpload ? 'Review monthly PDFs' : 'Review monthly sales', route('imports.index', $q)] : null,
        ]);
    @endphp

    <section class="work-home" aria-labelledby="dash-h">
        <div class="valley">
            <div class="eyeline">{{ $closedMonth ? $period->format('F Y').' is closed' : $period->format('F Y').' at a glance' }}</div>
            <h1 id="dash-h">Welcome back, {{ str($user->name)->before(' ') }}.</h1>
            <p>{{ count($actions) ? count($actions).' '.(count($actions) === 1 ? 'item needs' : 'items need').' your attention.' : 'Your monthly checks are up to date.' }}</p>
            <a href="{{ route('workspace.board', $q) }}" class="workspace-link">Open work board <x-icon name="arrow" /></a>
        </div>
        @if ($tasks)
            <nav class="task-links" aria-label="Common tasks">
                @foreach ($tasks as [$icon, $label, $hint, $url])
                    <a href="{{ $url }}">
                        <i><x-icon :name="$icon" :size="21" /></i>
                        <span><b>{{ $label }}</b><small>{{ $hint }}</small></span>
                        <x-icon name="arrow" :size="16" />
                    </a>
                @endforeach
            </nav>
        @endif
    </section>

    @if ($filtered)
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-warn-soft p-3 text-warn">
            <span>Sales filters apply to the chart and sales breakdown only.</span>
            <a class="btn btn-sm" href="{{ route('dashboard', $q) }}">Clear filters</a>
        </div>
    @endif
    <div class="home-grid">
        <section class="card" aria-labelledby="money-h">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="card-title" id="money-h">Sales &amp; collections</h2>
                <a class="workspace-link" href="{{ route('workspace.sales', $q + $filtered) }}">Full overview <x-icon name="arrow" :size="15" /></a>
            </div>
            <dl class="month-numbers">
                @foreach ([['Net invoices', $money['invoiced']], ['Payments received', $money['received']], ['Balance due', $money['outstanding']]] as [$name, $value])
                    <div><dt>{{ $name }}</dt><dd>{{ fmt_rs($value) }}</dd></div>
                @endforeach
            </dl>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3">
                <b>Sales over six months</b><span class="text-xs text-muted">Ex-factory value · Rs in thousands</span>
            </div>
            @if ($hasTrend)
                @include('sales::_trend')
            @else
                <div class="rounded-xl bg-sunk p-4 text-sm text-muted">
                    <b class="block text-ink">No confirmed sales in the last six months</b>
                    This chart shows distributor sales to customers and direct customer sales. Invoices to distributors appear in the totals above.
                </div>
            @endif
        </section>
        {{-- Needs your attention --}}
        <section class="card" aria-labelledby="todo-h">
            <x-card-head id="todo-h" title="Needs your attention" icon="bell" tone="c5">
                @if ($actions)<span class="chip chip-warn">{{ count($actions) }} to do</span>@endif
            </x-card-head>
            @if ($actions)
                <ul class="m-0 flex list-none flex-col gap-2 p-0">
                    @foreach (array_slice($actions, 0, $shownActions) as $a)
                        @include('sales::_attention', ['a' => $a, 'icon' => $attnIcon])
                    @endforeach
                </ul>
                @if (count($actions) > $shownActions)
                    <details class="attn-more">
                        <summary class="link-btn -ml-2 inline-flex items-center">Show {{ count($actions) - $shownActions }} more</summary>
                        <ul class="m-0 mt-2 flex list-none flex-col gap-2 p-0">
                            @foreach (array_slice($actions, $shownActions) as $a)
                                @include('sales::_attention', ['a' => $a, 'icon' => $attnIcon])
                            @endforeach
                        </ul>
                    </details>
                @endif
            @else
                <div class="flex flex-1 items-center gap-3 rounded-2xl bg-ok-soft px-4 py-3.5 font-semibold text-ok">
                    <span class="flex size-9 flex-none items-center justify-center rounded-full bg-ok text-surface"><x-icon name="check" /></span>
                    No outstanding file, customer or stock checks.
                </div>
            @endif
            <a class="workspace-link mt-auto" href="{{ route('workspace.board', $q) }}">All tasks <x-icon name="arrow" :size="15" /></a>
        </section>


    </div>
    @if ($recent !== null)
        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="card-title">Recent invoices</h2>
                <a class="workspace-link" href="{{ route('invoices.index', $q) }}">Billing desk <x-icon name="arrow" :size="15" /></a>
            </div>
            @include('sales::_recent')
        </section>
    @endif
    <div id="month-lock" class="flex flex-wrap items-center justify-between gap-2">
        <a class="workspace-link" href="{{ route('workspace.close', $q) }}">Month-end checklist · {{ $confirmed }} of {{ $files }} files confirmed <x-icon name="arrow" /></a>
        @if ($money['payroll'] !== null)
            <a href="{{ route('payroll.index', $q) }}" class="workspace-link">Net payroll · {{ fmt_rs($money['payroll']) }}</a>
        @endif
        <x-refresh-button />
    </div>
    <details class="fold dashboard-more" @if ($filtered) open @endif>
        <summary>Sales breakdown by distributor, product and rep</summary>
        <div class="flex flex-col gap-5">@include('sales::_overview')</div>
    </details>
    @endif
</x-layouts.app>
