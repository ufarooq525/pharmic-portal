@php
    $q = ['period' => $period->format('Y-m')];
    $confirmed = collect($checklist)->where('tone', 'ok')->count();
    $files = count($checklist);
    $open = $files - $confirmed;
    $user = auth()->user();
    $canUpload = $user->can('imports.view') && $user->can('imports.upload');
    $shownActions = 3;
    $attnIcon = ['bad' => 'alert', 'warn' => 'alert', 'mute' => 'upload', 'info' => 'file', 'ok' => 'check'];
    $initials = fn (string $name) => collect(preg_split('/\s+/', trim($name)))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    $passing = array_filter([
        $files && $open === 0 ? 'All '.$files.' customer-wise files are in' : null,
        ! collect($actions)->contains('what', 'Invoices without a medical rep') ? 'Every invoice names a medical rep' : null,
        ! collect($actions)->contains('cta', 'Assign') ? 'Every distributor customer has a medical rep' : null,
        ! collect($actions)->contains('cta', 'Inventory') ? 'Every product has enough stock' : null,
    ]);
    $title = match (true) {
        $home => 'Home',
        $board => 'Work board',
        default => 'Closing checklist',
    };
@endphp
<x-layouts.app :title="$title">
    @if ($board)
        @include('sales::_board')
    @elseif (request()->routeIs('workspace.close'))
        <x-page-header title="Closing checklist" :sub="'Check your work for '.$period->format('F Y').' before closing.'">
            <a href="{{ route('workspace.board', $q) }}" class="btn">Open work board</a>
        </x-page-header>
        @include('sales::_month-end')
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
                    <a href="{{ $url }}" data-task="{{ $icon }}">
                        <i><x-icon :name="$icon" :size="21" /></i>
                        <span><b>{{ $label }}</b><small>{{ $hint }}</small></span>
                        <x-icon name="arrow" :size="16" />
                    </a>
                @endforeach
            </nav>
        @endif
    </section>

    <div class="home-grid">
        <section class="card" aria-labelledby="money-h">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="card-title" id="money-h">Sales &amp; collections</h2>
                <a class="workspace-link" href="{{ route('workspace.sales', $q) }}">Full overview <x-icon name="arrow" :size="15" /></a>
            </div>
            <dl class="month-numbers">
                @foreach ([['Net sales at trade price', $invoiceMonths ? last($invoiceMonths)['value'] : 0], ['Payments received', $money['received']], ['To collect', $money['toCollect']], ['Stock value at cost', $stockValue]] as [$name, $value])
                    <div><dt>{{ $name }}</dt><dd>{{ fmt_rs($value, 2) }}</dd></div>
                @endforeach
            </dl>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3">
                <b>Sales, last six months</b><span class="text-xs text-muted">From your invoices, at trade price</span>
            </div>
            @if ($invoiceMonths && last($invoiceMonths)['documents'])
                @include('sales::_trend', ['trend' => $invoiceMonths])
            @else
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-sunk p-4">
                    @if ($invoiceMonths)
                        <b>No company invoices in {{ $period->format('F Y') }} yet.</b>
                        @can('invoices.issue')
                            <a class="btn btn-primary" href="{{ route('invoices.index', $q + ['new' => 1]) }}">Create invoice</a>
                        @endcan
                    @else
                        <b>Invoice history starts in {{ \Carbon\CarbonImmutable::parse(config('pharmic.go_live'))->format('F Y') }}.</b>
                    @endif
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
    @if ($invoiceMonths)
        @include('sales::_home-profit', ['months' => $invoiceMonths])
    @endif
    @if ($recent !== null)
        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="card-title">Recent invoices</h2>
                <a class="workspace-link" href="{{ route('invoices.index', $q) }}">Invoices <x-icon name="arrow" :size="15" /></a>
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
    <span class="text-sm text-muted">Working month · {{ $period->format('F Y') }} is {{ $closedMonth ? 'closed' : 'open' }}</span>
    @endif
</x-layouts.app>
