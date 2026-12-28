@php
    $register = $direct ? 'direct' : ($all ? 'all' : 'distributor');
    $listRoute = 'customers.'.$register.'.index';
    $title = $direct ? 'Direct customers' : ($all ? 'All customers' : 'Distributor customers');
    $month = ['period' => $period->format('Y-m')];
    $listQuery = ['register' => $register] + $month;
    $options = ['product' => ['Product', $products], 'rep' => ['Medical rep', $repOptions]];
    if (! $direct && ! $all) {
        $options = ['distributor' => ['Distributor', $distributors]] + $options;
    }
    $p = $period;
    $state = function ($c) use ($p) {
        if ($c->last_seen->gte($p)) return $c->first_seen->equalTo($p) ? ['New this month', 'info'] : ['Bought this month', 'ok'];
        if ($c->last_seen->gte($p->subMonths(2))) return ['No purchase', 'mute'];
        return ['Inactive', 'bad'];
    };
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :sub="$direct ? ($canLedger ? 'We invoice these customers directly. Balances include all months.' : 'Customers we invoice directly.') : ($all ? 'Direct and distributor customers together. Choose a medical rep to see all their sales customer by customer.' : 'Customers who buy through a distributor. Sales come from confirmed monthly files.')">
        @if (! $direct && auth()->user()->can('imports.view'))
            <a class="btn btn-primary" href="{{ route('imports.index', $month + ['distributor' => $distributorId]) }}"><x-icon name="upload" /> Distributor files</a>
        @endif
        @if ($canAddDirect && ! $addingDirect && ! $editingDirect)
            <a href="{{ route('customers.direct.index', $month + ['add' => 'direct']) }}#direct-form" data-drawer="#direct-form" class="btn btn-primary"><x-icon name="plus" :size="16" /> New direct customer</a>
        @endif
        <x-print-export :export="route('customers.export', $listQuery + request()->query())" />
    </x-page-header>

    <nav class="tabs" aria-label="Customer register">
        @if ($canSeeDirect)
            <a class="tab" href="{{ route('customers.direct.index', $month) }}" @if ($direct) aria-current="page" @endif>Direct customers</a>
        @endif
        @if ($distributors->isNotEmpty() || ! $direct)
            <a class="tab" href="{{ route('customers.distributor.index', $month) }}" @unless ($direct || $all) aria-current="page" @endunless>Distributor customers</a>
        @endif
        @if ($canSeeDirect && $distributors->isNotEmpty())
            <a class="tab" href="{{ route('customers.all.index', $month) }}" @if ($all) aria-current="page" @endif>All customers</a>
        @endif
    </nav>
    @if (! $direct && $distributorId && ($selected = $distributors->firstWhere('id', $distributorId)))
        <div class="flex flex-wrap items-center gap-3">
            <b>{{ $selected->name }}</b>
            @can('distributors.view')<a class="workspace-link" href="{{ route('distributors.index', ['distributor' => $selected->id]) }}">Distributor profile</a>@endcan
            @can('ledger.view')<a class="workspace-link" href="{{ route('ledger.index', $month + ['account' => 'd:'.$selected->id]) }}">Distributor statement</a>@endcan
        </div>
    @endif

    @if ($canAddDirect)
        @php($dc = $editingDirect)
        @php($dcReps = $dc ? $dc->medicalReps->pluck('id')->values() : collect())
        <section id="direct-form" class="card" aria-labelledby="dc-h" @unless ($addingDirect || $dc) data-drawer-source @endunless>
            <h2 id="dc-h" class="card-title">{{ $dc ? 'Edit '.$dc->name : 'Add a direct customer' }}</h2>
            <p class="m-0 text-[13px] text-muted">Your own customer, invoiced directly rather than through a distributor. Their invoices count in reports and, by default, towards their medical rep’s incentive, and they have their own ledger.</p>
            <form method="post" action="{{ $dc ? route('customers.direct.update', $dc) : route('customers.direct.store') }}" class="grid gap-4 sm:grid-cols-2">
                @csrf
                @if ($dc) @method('put') @endif
                <div class="flex flex-col gap-1.5 sm:col-span-2">
                    <label for="dc-name" class="label">Name</label>
                    <input id="dc-name" name="name" required maxlength="255" value="{{ old('name', $dc?->name) }}" class="field" placeholder="e.g. Al Shifa Pharmacy">
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="dc-area" class="label">Area / city</label>
                    <input id="dc-area" name="area" maxlength="255" value="{{ old('area', $dc?->area) }}" class="field">
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="dc-phone" class="label">Phone (for WhatsApp)</label>
                    <input id="dc-phone" name="phone" maxlength="30" inputmode="tel" value="{{ old('phone', $dc?->phone) }}" class="field">
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="dc-rep1" class="label">Medical rep</label>
                    <select id="dc-rep1" name="rep" class="field">
                        <option value="">No rep yet</option>
                        @foreach ($reps as $r)
                            <option value="{{ $r->id }}" @selected((int) old('rep', $dcReps[0] ?? 0) === $r->id)>{{ $r->name }} · {{ $r->territory->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="dc-code" class="label">Your customer code (optional)</label>
                    <input id="dc-code" name="code" maxlength="30" value="{{ old('code', $dc?->code) }}" class="field">
                </div>
                @include('distribution::_opening', ['opening' => $dc?->opening_balance ?? 0])
                <div class="flex gap-2 sm:col-span-2">
                    <button class="btn btn-primary">{{ $dc ? 'Save' : 'Add customer' }}</button>
                    @if ($addingDirect || $dc)
                        <a href="{{ route($listRoute, $month) }}" class="btn">Cancel</a>
                    @else
                        <button type="button" class="btn" data-drawer-close>Cancel</button>
                    @endif
                </div>
            </form>
        </section>
    @endif

    @if (request()->filled('focus'))
        <a class="workspace-link" href="{{ route($listRoute, $month + ['distributor' => 0]) }}">Show all {{ strtolower($title) }}</a>
    @endif
    <section class="card flex flex-col gap-4" aria-label="Customers" data-select-scope>
        {{-- Search on the left; the shared Distributor / Product / Medical rep bar on the right --}}
        <div class="customer-filters {{ $direct || $all ? 'direct-filters' : '' }}">
            <form method="get" class="flex min-w-0 items-end gap-2" role="search">
                <x-keep-page-size />
                @foreach ($listQuery + ['status' => $status] + $filters as $k => $v)
                    @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
                @endforeach
                <div class="flex flex-1 flex-col gap-1.5">
                    <label for="q" class="label">Search</label>
                    <x-search-box id="q" :value="$search" placeholder="Name, area or code" />
                </div>
                <button class="btn">Search</button>
            </form>
            <button class="btn register-filter-toggle" type="button" aria-controls="register-filters register-status" aria-expanded="{{ collect($filters)->filter()->isNotEmpty() || $status !== 'all' ? 'true' : 'false' }}">
                Filters and status · {{ fmt_num($customers->total()) }} {{ str('customer')->plural($customers->total()) }}
                <span aria-hidden="true">⌄</span>
            </button>
            <x-filter-bar id="register-filters" :show-scope="! $direct && ! $all" :filters="$filters" :keep="$listQuery + ['status' => $status, 'q' => $search]" :options="$options" />
        </div>

        @php($chips = collect(['needs_rep' => $statuses['needs_rep']])->merge(collect($statuses)->except('needs_rep')))
        <nav class="tabs" id="register-status" aria-label="Customer status">
            @foreach ($chips as $key => $label)
                <a href="{{ request()->fullUrlWithQuery(['status' => $key, 'page' => null]) }}" class="tab {{ $key === 'needs_rep' && $counts[$key] > 0 ? 'tab-attention' : '' }}" @if ($status === $key) aria-current="page" @endif>{{ $label }} · {{ $counts[$key] }}</a>
            @endforeach
        </nav>

        @if ($canAssign)
            {{-- Tick customers, choose a rep once, assign to all of them --}}
            <form id="bulk-reps" @if (! $customers->count()) inert data-empty-selection @endif method="post" action="{{ route('customers.reps.bulk') }}" data-ajax class="bulk-bar flex flex-wrap items-center gap-2 rounded-2xl bg-sunk px-3.5 py-2.5" aria-label="Assign a rep to the ticked customers">
                @csrf @method('put')
                <span class="min-w-28 text-[13px] font-bold" data-selected-count data-empty="Tick customers" aria-live="polite">Tick customers</span>
                <label for="bulk-rep1" class="sr-only">Rep for the ticked customers</label>
                <select id="bulk-rep1" name="rep" required class="field min-h-9 w-auto py-1 text-[13px]">
                    <option value="">Choose a rep…</option>
                    @foreach ($reps as $r)
                        <option value="{{ $r->id }}">{{ $r->name }} · {{ $r->territory->name }}</option>
                    @endforeach
                </select>
                <button class="btn btn-primary btn-sm" data-needs-selection disabled>Assign</button>
                @if ($matchingIds && count($matchingIds) <= 500)
                    <button type="button" class="link-btn" data-select-matching="bulk-reps" data-total="{{ count($matchingIds) }}" data-ids="{{ json_encode($matchingIds) }}">Select all {{ fmt_num(count($matchingIds)) }} matching</button>
                @endif
            </form>
            <div class="flex items-center gap-2 text-[13px]">
                <label class="phone-select mr-auto"><input type="checkbox" data-mobile-select> Select page</label>
                    <span class="text-muted">Sort:</span>
                    <a href="{{ request()->fullUrlWithQuery(['sort' => null, 'page' => null]) }}" @class(['font-bold' => $sort === 'name', 'text-muted' => $sort !== 'name'])>Name</a>
                    <span class="text-muted">·</span>
                    <a href="{{ request()->fullUrlWithQuery(['sort' => 'area', 'page' => null]) }}" @class(['font-bold' => $sort === 'area', 'text-muted' => $sort !== 'area'])>Area</a>
                </div>
        @endif

        <div class="table-wrap">
            <table class="data customer-table" data-cards="{{ $canAssign ? '1 2 3 6 9' : '1 2 5 8' }}">
                <colgroup>
                    @if ($canAssign)<col style="width:46px">@endif
                    @foreach (($direct ? [165,130,68,63,113,102,112,170] : [150,118,60,58,145,94,108,176]) as $width)<col style="width:{{ $width }}px">@endforeach
                </colgroup>
                <thead>
                <tr>
                    @if ($canAssign)<th scope="col" class="w-10"><label class="sr-only" for="select-all">Tick every customer on this page</label><input id="select-all" type="checkbox" class="size-4 accent-[var(--sky-accent)]" data-select-all></th>@endif
                    <th scope="col">Customer</th><th scope="col">{{ $direct ? ($canLedger ? 'Current balance' : 'Contact') : ($all ? 'Bought from' : 'Distributor') }}</th><th scope="col" class="r">{{ $period->format('M') }} units</th><th scope="col" class="r">Bonus</th><th scope="col" class="r">Sales at trade price (Rs) @unless ($direct)<small class="block">{{ $all ? 'Distributor sales net after 10% off' : 'Net after 10% off' }}</small>@endunless</th>
                    <th scope="col">{{ $direct ? ($canLedger ? 'Phone' : 'Added') : 'Last bought' }}</th><th scope="col">Status</th><th scope="col">Default medical rep</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($customers as $c)
                    @php($rowDirect = $c->distributor_id === $directId)
                    @php([$label, $tone] = $direct ? ($c->ledger_active ? ['Active', 'ok'] : ['Inactive', 'mute']) : $state($c))
                    <tr>
                        @if ($canAssign)<td><label class="sr-only" for="pick-{{ $c->id }}">Tick {{ $c->distributor_id === $directId ? $c->name : imported_name($c->name) }}</label><input id="pick-{{ $c->id }}" type="checkbox" name="customers[]" value="{{ $c->id }}" form="bulk-reps" class="size-4 accent-[var(--sky-accent)]" data-select-row></td>@endif
                        <td><span class="block font-bold" data-source-name="{{ $c->name }}">{{ $c->distributor_id === $directId ? $c->name : imported_name($c->name) }}</span><span class="text-[13px] text-muted">{{ $c->code ? 'Code '.$c->code.' · ' : '' }}{{ $c->area ?: 'No area' }}</span>
                            @if ($direct)
                                @if (isset($lastInvoices[$c->id]))
                                    <span class="block text-[12px] text-muted">Last invoice {{ \Carbon\CarbonImmutable::parse($lastInvoices[$c->id])->format('d M Y') }}</span>
                                @endif
                                <div class="no-print mt-2 flex flex-wrap items-center gap-2">
                                    @if ($canAddDirect)
                                        <a class="btn btn-sm row-icon" title="Edit {{ $c->name }}" aria-label="Edit {{ $c->name }}" data-force-drawer data-drawer="#direct-form" href="{{ route('customers.direct.index', $month + ['edit_direct' => $c->id]) }}#direct-form"><x-icon name="pencil" :size="17" /></a>
                                    @endif
                                    @include('distribution::_status', ['model' => $c, 'permission' => 'customers.delete', 'statusUrl' => route('customers.status', $c)])
                                    @if (auth()->user()->can('invoices.view') && auth()->user()->can('invoices.issue'))
                                        <a class="workspace-link" href="{{ route('invoices.index', $month + ['account' => 'c:'.$c->id, 'new' => 1]) }}">New invoice</a>
                                    @endif
                                </div>
                            @elseif ($canRename && ! $rowDirect)
                                <a class="no-print btn btn-sm row-icon" title="Correct customer name" aria-label="Edit name of {{ $c->name }}" href="#rename-{{ $c->id }}" data-force-drawer data-drawer="#rename-{{ $c->id }}"><x-icon name="pencil" :size="16" /></a>
                                <section id="rename-{{ $c->id }}" data-drawer-source class="no-print" data-drawer-size="narrow">
                                    <h2 class="card-title">Correct customer name</h2>
                                    <p>{{ $c->distributor->name }} · {{ $c->code ?: $c->area }}</p>
                                    <form action="{{ route('customers.rename', $c) }}" method="post" class="grid gap-3">
                                        @csrf @method('patch')
                                        <label class="label">Display name
                                            <input class="field" name="display_name" value="{{ $c->name }}" maxlength="255" required>
                                        </label>
                                        <small>The original PDF and matching details stay unchanged. You can still search by the previous name.</small>
                                        <button class="btn btn-primary">Save name</button>
                                    </form>
                                </section>
                            @endif
                        </td>
                        <td>
                            @if ($all && $rowDirect)
                                <span class="font-bold">Direct</span>
                                <span class="block text-[13px] text-muted">Our invoices</span>
                            @elseif (! $direct)
                                <a class="font-bold" href="{{ route('customers.distributor.index', $month + ['distributor' => $c->distributor_id]) }}">{{ $c->distributor->name }}</a>
                            @elseif ($canLedger)
                                @php($balance = (float) $balances[$c->id])
                                <strong>{{ fmt_rs(abs($balance), 2) }}</strong>
                                <span class="block text-[13px] text-muted">{{ $balance < 0 ? 'Paid in advance' : ($balance > 0 ? 'Outstanding' : 'Settled') }}</span>
                                <a class="workspace-link no-print" href="{{ route('ledger.index', $month + ['account' => 'c:'.$c->id, 'year' => $period->year]) }}">Statement</a>
                            @else
                                {{ $c->phone ?: '—' }}
                            @endif
                        </td>
                        <td class="r">{{ $c->month_units !== null ? fmt_num($c->month_units) : '' }}</td>
                        <td class="r">{{ (float) $c->month_bonus ? fmt_num($c->month_bonus) : '' }}</td>
                        @if (! $direct && ! $rowDirect && $c->month_value !== null)
                            @include('imports::_gross-net', ['row' => ['value' => $c->month_value, 'discount' => $c->month_discount, 'net' => $c->month_value - $c->month_discount]])
                        @else
                            <td class="r">{{ $c->month_value !== null ? fmt_price($c->month_value) : '' }}</td>
                        @endif
                        <td>{{ $direct ? (($canLedger ? $c->phone : $c->first_seen->format('M Y')) ?: '—') : $c->last_seen->format('M Y') }}</td>
                        <td><x-chip :tone="$tone">{{ $label }}</x-chip></td>
                        <td>
                            @if ($canAssign)
                                {{-- Saves as soon as a rep is picked --}}
                                <form method="post" action="{{ route('customers.reps', $c) }}" data-ajax data-saved-mark="rep-{{ $c->id }}" class="flex flex-wrap items-center gap-1.5">
                                    @csrf @method('put')
                                    @php($current = $c->medicalReps->first()?->id)
                                    <label for="rep-{{ $c->id }}" class="sr-only">Medical rep for {{ $c->distributor_id === $directId ? $c->name : imported_name($c->name) }}</label>
                                    <select id="rep-{{ $c->id }}" name="rep" data-autosubmit class="field min-h-9 w-auto max-w-48 py-1 text-[13px] {{ $current ? '' : 'border-warn' }}">
                                        <option value="">No rep</option>
                                        @foreach ($reps as $r)
                                            <option value="{{ $r->id }}" @selected($current === $r->id)>{{ $r->name }} · {{ $r->territory->name }}</option>
                                        @endforeach
                                    </select>
                                    <noscript><button class="btn btn-sm">Save</button></noscript>
                                </form>
                                <a href="{{ route('customers.products.edit', ['customer' => $c] + $month) }}" data-force-drawer data-drawer="#product-reps" class="inline-flex items-center min-h-10 text-sm font-semibold text-accent print:hidden">Product reps</a>
                                <a href="{{ route('customers.salesmen.edit', ['customer' => $c] + $month) }}" data-force-drawer data-drawer="#product-salesmen" class="inline-flex items-center min-h-10 text-sm font-semibold text-accent print:hidden">Salesmen</a>
                            @else
                                {{ $c->medicalReps->first()?->name ?? 'Not assigned' }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $canAssign ? 9 : 8 }}"><x-empty>{{ $direct ? 'No direct customers match. Clear the filters or add a customer.' : ($all ? 'No customers match. Clear the filters.' : 'No customers match. Clear the filters or check the distributor’s monthly file.') }}</x-empty>
                        @if ($canAddDirect)<a class="btn" data-drawer="#direct-form" href="{{ route('customers.direct.index', $month + ['add' => 'direct']) }}#direct-form">New direct customer</a>@endif
                        @if (! $direct && auth()->user()->can('imports.view'))<a class="btn" href="{{ route('imports.index', $month) }}">Distributor files</a>@endif
                        <a class="btn" href="{{ route($listRoute, $month + ['distributor' => 0]) }}">Show all customers</a>
                    </td></tr>
                @endforelse
                </tbody>
                @if ($customers->count())
                    <tfoot>
                    <tr class="font-bold">
                        @if ($canAssign)<td></td>@endif
                        <td colspan="2">Total, {{ $period->format('F Y') }} · {{ fmt_num($customers->total()) }} {{ str('customer')->plural($customers->total()) }}</td>
                        <td class="r">{{ fmt_num($totals->units) }}</td><td class="r">{{ fmt_num($totals->bonus) }}</td>@if ($direct)
                            <td class="r">{{ fmt_price($totals->value) }}</td>
                        @else
                            @include('imports::_gross-net', ['row' => ['value' => $totals->value, 'discount' => $totals->discount, 'net' => $totals->value - $totals->discount]])
                        @endif
                        <td colspan="3" class="text-[13px] font-normal text-muted">
                            @if ($all)
                                Direct invoices {{ fmt_price($totals->direct_value) }} + distributor customers {{ fmt_price($totals->value - $totals->direct_value - $totals->discount) }} net (files less 10%).
                            @else
                                {{ $direct ? 'From direct invoices, net of returns and credit notes.' : 'From the distributors’ files, for checking only. The discount leaves balances unchanged.' }}
                            @endif
                        </td>
                    </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        {{ $customers->links() }}
        @unless ($direct)
            <p class="text-[13px] text-muted">Customers match by distributor and original customer code, or by the original name and area for files without codes. Only the distributor has a company ledger.</p>
        @endunless
    </section>
</x-layouts.app>
