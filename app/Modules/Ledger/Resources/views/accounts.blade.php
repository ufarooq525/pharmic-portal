@php
    $month = ['period' => $period->format('Y-m')];
    $filters = [
        'balance' => ['Balance', 'All balances', ['outstanding' => 'Outstanding', 'advance' => 'In advance', 'settled' => 'Settled']],
        'status' => ['Status', 'Any status', ['active' => 'Active', 'inactive' => 'Inactive']],
    ];
    $sort = request('sort') ?: 'balance';
    $direction = request('direction') ?: ($sort === 'name' ? 'asc' : 'desc');
    $query = request()->only(['search','type','area','category','balance','status','sort','direction','page','per_page']);
@endphp
<x-layouts.app title="Accounts ledger">
    <x-page-header title="Accounts ledger" sub="Current balances across all months · {{ today()->format('j M Y') }}">
        @if(auth()->user()->visibleDistributorIds() === null)
            <a class="btn" href="{{ route('suppliers.index',$month) }}">Supplier ledger</a>
        @endif
        <a class="btn" href="{{ route('ledger.cash',$month) }}">Salesman cash</a>
        @can('ledger.record')
            <a class="btn" data-no-soft href="{{ asset('offline/index.html') }}">Offline work</a>
        @endcan
        @if ($directId && request('type') !== 'distributor')
            <a class="btn btn-primary" href="{{ route('ledger.direct',$month) }}">Direct sales statement</a>
        @endif
        <a class="btn" href="{{ route('ledger.balances.export', $month + ['type' => request('type')]) }}" data-no-soft><x-icon name="download" :size="16" /> {{ $period->format('M Y') }} balances (CSV)</a>
        <x-pdf-actions :url="route('ledger.balances.export', $month + ['type' => request('type')])" />
    </x-page-header>
    <nav class="tabs" aria-label="Ledger accounts">
        @foreach (['' => 'All accounts', 'customer' => 'Direct customers', 'distributor' => 'Distributors'] as $key => $label)
            <a class="tab" href="{{ route('ledger.index', $month + ['type' => $key ?: null]) }}" @if ((string) request('type') === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if ($reps->isNotEmpty())
        <form method="get" action="{{ route('ledger.direct') }}" class="flex flex-wrap items-end gap-2 no-print" aria-label="Medical rep ledger">
            <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
            <label class="label min-w-0" for="rep-ledger">Medical rep ledger
                <select id="rep-ledger" name="rep" class="field mt-1" data-search required>
                    <option value="">Choose a medical rep</option>
                    @foreach ($reps as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </label>
            <button class="btn">Open rep ledger</button>
            <span class="text-[13px] text-muted">Their sales, collections and what is still due, for {{ $period->format('F Y') }}.</span>
        </form>
    @endif
    <section class="book-stats" aria-label="Balances for the selected account type{{ request('area') ? ' in '.request('area') : '' }}">
        <div class="book-focus"><span>Total outstanding{{ request('area') ? ' · '.request('area') : '' }}</span><strong>{{ fmt_rs($summary->due, 2) }}</strong></div>
        @foreach (['accounts' => 'Total accounts', 'outstanding' => 'Outstanding', 'advance' => 'In advance', 'settled' => 'Settled'] as $key => $label)
            <a class="flex" href="{{ route('ledger.index', $month + ['type' => request('type'), 'area' => request('area'), 'balance' => $key === 'accounts' ? null : $key]) }}">
                <span>{{ $label }}</span><strong>{{ fmt_num($summary->$key) }}</strong>
            </a>
        @endforeach
    </section>
    <section class="card book-register" aria-label="Account directory">
        <form method="get" action="{{ route('ledger.index') }}" class="book-filters">
            <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
            @if (request('type'))<input type="hidden" name="type" value="{{ request('type') }}">@endif
            <label class="book-search">Find account
                <input id="ledger-search" class="field" type="search" name="search" maxlength="255" placeholder="Name, code, phone, city" enterkeyhint="search" value="{{ request('search') }}">
            </label>
            <button class="btn book-filter-toggle" type="button" aria-expanded="{{ request()->anyFilled(['area','balance','category','status','sort']) ? 'true' : 'false' }}" aria-controls="book-options">Filters &amp; sort</button>
            <div class="book-options" id="book-options">
                <label>City / area
                    <select name="area" class="field" data-autosubmit>
                        <option value="">All areas</option>
                        @foreach ($areas as $area)
                            <option value="{{ $area }}" @selected(request('area') === $area)>{{ $area }}</option>
                        @endforeach
                    </select>
                </label>
                @foreach ($filters as $key => [$label, $all, $choices])
                    <label>{{ $label }}
                        <select name="{{ $key }}" class="field" data-native data-autosubmit>
                            <option value="">{{ $all }}</option>
                            @foreach ($choices as $value => $text)
                                <option value="{{ $value }}" @selected(request($key) === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <label>Category
                    <input name="category" value="{{ request('category') }}" class="field" list="book-categories" placeholder="Any category" data-autosubmit>
                    <datalist id="book-categories"><option>Pharmacy</option><option>Retailer</option><option>Hospital</option></datalist>
                </label>
                <div class="book-sort">
                    <label>Sort by
                        <select name="sort" class="field" data-native data-autosubmit>
                            @foreach (['balance' => 'Balance', 'name' => 'Name', 'latest' => 'Last transaction'] as $value => $text)
                                <option value="{{ $value }}" @selected($sort === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                    <input type="hidden" name="direction" value="{{ $direction }}">
                    <a class="btn" aria-label="Sort {{ $direction === 'asc' ? 'descending' : 'ascending' }}" href="{{ request()->fullUrlWithQuery(['direction' => $direction === 'asc' ? 'desc' : 'asc', 'page' => null]) }}">{{ $direction === 'asc' ? '↑' : '↓' }}</a>
                </div>
                <a class="btn" href="{{ route('ledger.index', $month + ['type' => request('type')]) }}">Clear</a>
            </div>
            <noscript><button class="btn">Apply</button></noscript>
        </form>
        <div class="table-wrap">
            <table class="data book-table" data-cards="1 3 7 10">
                <thead><tr>
                    <th>Account name</th><th>Code</th><th>Type</th><th>Phone</th><th>City / area</th>
                    @if ($people !== null)<th>Medical rep</th><th>Salesman</th>@endif
                    <th class="r">Opening (Rs)</th><th class="r">Balance (Rs)</th><th>Status</th><th>Last transaction</th><th>Actions</th>
                </tr></thead>
                <tbody>
                    @foreach ($accounts as $row)
                        @php
                            $url = route('ledger.index', $month + ['account' => $row->key] + $query);
                            $kind = $row->client_id ? 'Direct customer' : 'Distributor';
                        @endphp
                        <tr>
                            <td><a class="book-name" data-row-target href="{{ $url }}">{{ $row->name }}</a><small class="text-muted">Created {{ fmt_timestamp($row->created_at) }}</small></td>
                            <td>{{ $row->code ?: $row->key }}</td>
                            <td>{{ $kind }}@if ($row->categories)<small>{{ implode(' · ', $row->categories) }}</small>@endif</td>
                            <td>{{ $row->phone ?: '—' }}</td><td>{{ $row->city ?: '—' }}</td>
                            @if ($people !== null)
                                @php($who = $row->client_id ? ($people[(int) $row->client_id] ?? null) : null)
                                <td>{{ $who && $who['reps'] ? implode(', ', $who['reps']) : '—' }}</td>
                                <td>{{ $who && $who['salesmen'] ? implode(', ', $who['salesmen']) : '—' }}</td>
                            @endif
                            <td class="r">{{ fmt_price($row->opening_balance) }}</td>
                            <td class="r"><b>{{ fmt_price(abs($row->balance)) }}</b>
                                <small class="{{ $row->balance > 0 ? 'text-warn' : ($row->balance < 0 ? 'text-softfg' : 'text-ok') }}">{{ $row->balance > 0 ? 'Outstanding' : ($row->balance < 0 ? 'In advance' : 'Settled') }}</small>
                            </td>
                            <td><x-chip :tone="$row->ledger_active ? 'ok' : 'mute'">{{ $row->ledger_active ? 'Active' : 'Inactive' }}</x-chip></td>
                            <td>{{ $row->latest ? \Carbon\CarbonImmutable::parse($row->latest)->format('d M Y') : '—' }}</td>
                            <td><div class="book-actions">
                                <a class="btn btn-sm" href="{{ $url }}" aria-label="Open ledger for {{ $row->name }}">Open</a>
                                @if ($canRecord)
                                    <a class="btn btn-sm" data-force-drawer data-drawer="#pay-form" href="{{ $url }}#pay-form" aria-label="Record payment for {{ $row->name }}">Payment</a>
                                @endif
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($accounts->isEmpty())
            <x-empty>{{ $summary->accounts ? 'No accounts match these filters.' : 'No accounts are available.' }}</x-empty>
            @if ($summary->accounts)
                <a class="btn self-start" href="{{ route('ledger.index', $month) }}">Show all accounts</a>
            @else
                @can('customers.view')<a class="btn self-start" href="{{ route('customers.index') }}">Open customers</a>@endcan
            @endif
        @endif
        {{ $accounts->links() }}
    </section>
</x-layouts.app>
