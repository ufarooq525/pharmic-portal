@php
    $month = ['period' => $period->format('Y-m')];
    $filters = [
        'balance' => ['Balance', 'All balances', ['outstanding' => 'Outstanding', 'advance' => 'In advance', 'settled' => 'Settled']],
        'status' => ['Status', 'Any status', ['active' => 'Active', 'inactive' => 'Inactive']],
    ];
    $sort = request('sort') ?: 'balance';
    $direction = request('direction') ?: ($sort === 'name' ? 'asc' : 'desc');
    $query = request()->only(['search','type','area','category','balance','status','sort','direction','page','per_page']);
    $types = ['' => 'All accounts', 'customer' => 'Direct customers', 'distributor' => 'Distributors'];
    $export = route('ledger.balances.export', $month + ['type' => request('type')]);
    $activeCount = collect(['area', 'balance', 'category', 'status'])->filter(fn ($key) => request()->filled($key))->count();
    $customSort = $sort !== 'balance' || $direction !== 'desc';
    $filtered = $activeCount || request()->filled('search');
@endphp
<x-layouts.app title="Accounts ledger">
    <x-page-header title="Accounts ledger" sub="Balances today · {{ today()->format('j M Y') }}">
        <details class="menu book-menu">
            <summary class="btn list-none">Other ledgers <span aria-hidden="true">▾</span></summary>
            <div class="menu-list">
                @if ($directId && request('type') !== 'distributor')
                    <a class="menu-item" href="{{ route('ledger.direct',$month) }}">Direct sales statement</a>
                @endif
                @if(auth()->user()->visibleDistributorIds() === null)
                    <a class="menu-item" href="{{ route('suppliers.index',$month) }}">Supplier ledger</a>
                @endif
                <a class="menu-item" href="{{ route('ledger.cash',$month) }}">Salesman cash</a>
                @can('ledger.record')
                    <a class="menu-item" data-no-soft href="{{ asset('offline/index.html') }}">Offline work</a>
                @endcan
            </div>
        </details>
        <details class="menu book-menu">
            <summary class="btn list-none"><x-icon name="download" :size="16" /> Export <span aria-hidden="true">▾</span></summary>
            <div class="menu-list">
                <div class="book-export-note">
                    <b>Balances on {{ $period->endOfMonth()->format('j M Y') }}</b>
                    <span>{{ $types[(string) request('type')] }} · Search and other filters do not apply.</span>
                </div>
                <a class="menu-item" href="{{ $export }}" data-no-soft>Download CSV</a>
                <x-pdf-actions :url="$export" menu />
            </div>
        </details>
    </x-page-header>
    <div class="book-switch">
    <nav class="tabs" aria-label="Ledger accounts">
        @foreach ($types as $key => $label)
            <a class="tab" href="{{ route('ledger.index', $month + ['type' => $key ?: null]) }}" @if ((string) request('type') === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if ($reps->isNotEmpty())
        <form method="get" action="{{ route('ledger.direct') }}" class="book-rep no-print" aria-label="Medical rep ledger">
            <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
            <label class="label min-w-0" for="rep-ledger">Medical rep ledger
                <select id="rep-ledger" name="rep" class="field mt-1" data-search required>
                    <option value="">Choose a medical rep</option>
                    @foreach ($reps as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </label>
            <button class="btn">Open rep ledger</button>
        </form>
    @endif
    </div>
    <section class="book-stats book-summary" aria-label="Balances for the selected account type{{ request('area') ? ' in '.request('area') : '' }}">
        <div class="book-focus"><span>Total outstanding{{ request('area') ? ' · '.request('area') : '' }}</span><strong>{{ fmt_rs($summary->due, 2) }}</strong></div>
        @foreach (['accounts' => 'Total accounts', 'outstanding' => 'Outstanding', 'advance' => 'In advance', 'settled' => 'Settled'] as $key => $label)
            <a class="flex" href="{{ route('ledger.index', $month + ['type' => request('type'), 'area' => request('area'), 'balance' => $key === 'accounts' ? null : $key]) }}" @if(request('balance') === $key) aria-current="true" @endif>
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
            <button class="btn book-filter-toggle" type="button" aria-expanded="{{ $activeCount || $customSort ? 'true' : 'false' }}" aria-controls="book-options">Filters <span>&amp; sort</span>@if($activeCount) ({{ $activeCount }}) @endif</button>
            <div class="book-results">
                <span role="status">{{ fmt_num($accounts->total()) }} {{ Str::plural('account', $accounts->total()) }}</span>
                @if ($filtered || $customSort)
                    <a href="{{ route('ledger.index', $month + ['type' => request('type')]) }}">Clear filters</a>
                @endif
                <label class="book-more"><input type="checkbox" aria-controls="account-list"> More columns</label>
            </div>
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
            </div>
            <noscript><button class="btn">Apply</button></noscript>
        </form>
        @if (request()->anyFilled(['search', 'balance', 'status', 'category']))
            <p class="text-[13px] text-muted">Totals above cover {{ strtolower($types[(string) request('type')]) }}{{ request('area') ? ' in '.request('area') : '' }}. Search, balance, status and category narrow this list only.</p>
        @endif
        <div class="table-wrap">
            <table id="account-list" class="data book-table" data-cards="1 2 3 last">
                <thead><tr>
                    <th>Account name</th><th>City / area</th><th class="r">Balance (Rs)</th>
                    <th class="book-extra">Phone</th><th class="book-extra r">Opening (Rs)</th>
                    @if ($people !== null)<th>Medical rep</th><th>Salesman</th>@endif
                    <th class="book-extra">Status</th><th>Last transaction</th><th>Actions</th>
                </tr></thead>
                <tbody>
                    @foreach ($accounts as $row)
                        @php
                            $url = route('ledger.index', $month + ['account' => $row->key] + $query);
                            $kind = $row->client_id ? 'Direct customer' : 'Distributor';
                            $who = $row->client_id ? ($people[(int) $row->client_id] ?? null) : null;
                        @endphp
                        <tr>
                            <td><a class="book-name" data-row-target href="{{ $url }}">{{ $row->name }}</a>
                                <small class="text-muted">{{ $row->code ?: $row->key }} · {{ $kind }}{{ $row->ledger_active ? '' : ' · Inactive' }}</small>
                                @if ($row->categories)<small>{{ implode(' · ', $row->categories) }}</small>@endif
                            </td>
                            <td>{{ $row->city ?: '—' }}</td>
                            <td class="r"><b>{{ fmt_price(abs($row->balance)) }}</b>
                                <small class="{{ $row->balance > 0 ? 'text-warn' : ($row->balance < 0 ? 'text-softfg' : 'text-ok') }}">{{ $row->balance > 0 ? 'Outstanding' : ($row->balance < 0 ? 'In advance' : 'Settled') }}</small>
                            </td>
                            <td class="book-extra">{{ $row->phone ?: '—' }}</td>
                            <td class="book-extra r">{{ fmt_price($row->opening_balance) }}</td>
                            @if ($people !== null)
                                <td>{{ $who && $who['reps'] ? implode(', ', $who['reps']) : '—' }}</td>
                                <td>{{ $who && $who['salesmen'] ? implode(', ', $who['salesmen']) : '—' }}</td>
                            @endif
                            <td class="book-extra">
                                <x-chip :tone="$row->ledger_active ? 'ok' : 'mute'">{{ $row->ledger_active ? 'Active' : 'Inactive' }}</x-chip>
                                <small class="text-muted">Created {{ fmt_timestamp($row->created_at) }}</small>
                            </td>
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
            <x-empty>{{ $filtered ? 'No accounts match these filters.' : 'No accounts are available.' }}</x-empty>
            @if ($filtered || request('type'))
                <a class="btn self-start" href="{{ route('ledger.index', $month) }}">Show all accounts</a>
            @else
                @can('customers.view')<a class="btn self-start" href="{{ route('customers.index') }}">Open customers</a>@endcan
            @endif
        @endif
        {{ $accounts->links() }}
    </section>
</x-layouts.app>
