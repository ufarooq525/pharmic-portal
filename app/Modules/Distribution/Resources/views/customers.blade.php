@php
    $p = $period;
    $state = function ($c) use ($p) {
        if ($c->last_seen->gte($p)) return $c->first_seen->equalTo($p) ? ['New this month', 'info'] : ['Bought this month', 'ok'];
        if ($c->last_seen->gte($p->subMonths(2))) return ['No purchase', 'mute'];
        return ['Inactive', 'bad'];
    };
@endphp
<x-layouts.app title="Customers" description="Customer register: distributors' customers from their monthly files, and your own direct customers.">
    <x-page-header title="Customers" sub="Each distributor’s customers, added from their customer-wise files (never deleted). Assign each one a medical rep here. Your own direct customers are listed too, and invoiced directly.">
        @if ($canAddDirect && ! $addingDirect && ! $editingDirect)
            <a href="{{ route('customers.index', ['add' => 'direct']) }}#direct-form" data-drawer="#direct-form" class="btn btn-primary"><x-icon name="plus" :size="16" /> New direct customer</a>
        @endif
        <x-print-export :export="route('customers.export', request()->query())" />
    </x-page-header>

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
                        <a href="{{ route('customers.index') }}" class="btn">Cancel</a>
                    @else
                        <button type="button" class="btn" data-drawer-close>Cancel</button>
                    @endif
                </div>
            </form>
        </section>
    @endif

    @if (request()->filled('focus'))
        <a class="workspace-link" href="{{ route('customers.index') }}">All customers</a>
    @endif
    <section class="card flex flex-col gap-4" aria-label="Customers" data-select-scope>
        {{-- Search on the left; the shared Distributor / Product / Medical rep bar on the right --}}
        <div class="customer-filters">
            <form method="get" class="flex min-w-0 items-end gap-2" role="search">
                <x-keep-page-size />
                @foreach (['period' => $period->format('Y-m'), 'status' => $status] + $filters as $k => $v)
                    @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
                @endforeach
                <div class="flex flex-1 flex-col gap-1.5">
                    <label for="q" class="label">Search</label>
                    <x-search-box id="q" :value="$search" placeholder="Name, area or customer code" />
                </div>
                <button class="btn">Search</button>
            </form>
            <x-filter-bar :filters="$filters" :keep="['period' => $period->format('Y-m'), 'status' => $status, 'q' => $search]" :options="['distributor' => ['Distributor', $distributors], 'product' => ['Product', $products], 'rep' => ['Medical rep', $repOptions]]" />
        </div>

        @php($chips = collect(['needs_rep' => $statuses['needs_rep']])->merge(collect($statuses)->except('needs_rep')))
        <nav class="tabs" aria-label="Customer status">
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
            <table class="data customer-table" data-cards="{{ $canAssign ? '1 2 6 9' : '1 5 8' }}">
                <colgroup>
                    @if ($canAssign)<col style="width:46px">@endif
                    @foreach ([180,145,80,76,138,108,126,212] as $width)<col style="width:{{ $width }}px">@endforeach
                </colgroup>
                <thead>
                <tr>
                    @if ($canAssign)<th scope="col" class="w-10"><label class="sr-only" for="select-all">Tick every customer on this page</label><input id="select-all" type="checkbox" class="size-4 accent-[var(--sky-accent)]" data-select-all></th>@endif
                    <th scope="col">Customer</th><th scope="col">Distributor</th><th scope="col" class="r">{{ $period->format('M') }} units</th><th scope="col" class="r">Bonus</th><th scope="col" class="r">Sales at trade price (Rs)</th>
                    <th scope="col">Last bought</th><th scope="col">Status</th><th scope="col">Medical rep</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($customers as $c)
                    @php([$label, $tone] = $c->distributor_id === $directId ? ($c->ledger_active ? ['Active', 'ok'] : ['Inactive', 'mute']) : $state($c))
                    <tr>
                        @if ($canAssign)<td><label class="sr-only" for="pick-{{ $c->id }}">Tick {{ $c->distributor_id === $directId ? $c->name : imported_name($c->name) }}</label><input id="pick-{{ $c->id }}" type="checkbox" name="customers[]" value="{{ $c->id }}" form="bulk-reps" class="size-4 accent-[var(--sky-accent)]" data-select-row></td>@endif
                        <td><span class="block font-bold" data-source-name="{{ $c->name }}">{{ $c->distributor_id === $directId ? $c->name : imported_name($c->name) }}</span><span class="text-[13px] text-muted">{{ $c->code ? 'Code '.$c->code.' · ' : '' }}{{ $c->area ?: 'No area' }}</span>
                            @if ($c->distributor_id === $directId && ($canAddDirect || auth()->user()->can('customers.delete')))
                                <div class="mt-2 flex items-center gap-2">
                                    @if ($canAddDirect)
                                        <a class="btn btn-sm row-icon" title="Edit {{ $c->name }}" aria-label="Edit {{ $c->name }}" data-force-drawer data-drawer="#direct-form" href="{{ route('customers.index', ['period' => $period->format('Y-m'), 'edit_direct' => $c->id]) }}#direct-form"><x-icon name="pencil" :size="17" /></a>
                                    @endif
                                    @include('distribution::_status', ['model' => $c, 'permission' => 'customers.delete', 'statusUrl' => route('customers.status', $c)])
                                </div>
                            @endif
                        </td>
                        <td>
                            {{ $c->distributor->name }}
                            @if ($c->distributor_id === $directId)
                                <div class="flex flex-wrap gap-3 text-[12px] font-bold">
                                    @if (auth()->user()->can('invoices.view') && auth()->user()->can('invoices.issue'))
                                        <a href="{{ route('invoices.index', ['period' => $period->format('Y-m'), 'account' => 'c:'.$c->id, 'new' => 1]) }}">New invoice</a>
                                    @endif
                                    @can('ledger.view')
                                        <a href="{{ route('ledger.index', ['period' => $period->format('Y-m'), 'account' => 'c:'.$c->id, 'year' => $period->year]) }}">Statement</a>
                                    @endcan
                                </div>
                            @endif
                        </td>
                        <td class="r">{{ $c->month_units !== null ? fmt_num($c->month_units) : '' }}</td>
                        <td class="r">{{ (float) $c->month_bonus ? fmt_num($c->month_bonus) : '' }}</td>
                        <td class="r">{{ $c->month_value !== null ? fmt_num($c->month_value) : '' }}</td>
                        <td class="whitespace-nowrap">{{ $c->last_seen->format('M Y') }}</td>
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
                            @else
                                {{ $c->medicalReps->first()?->name ?? 'Not assigned' }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $canAssign ? 9 : 8 }}"><x-empty>No customers match. Customers appear here once a distributor file is confirmed, or when you add a direct customer.</x-empty>
                        @if ($canAddDirect)<a class="btn" data-drawer="#direct-form" href="{{ route('customers.index', ['add' => 'direct']) }}#direct-form">New direct customer</a>@endif
                        @can('imports.view')<a class="btn" href="{{ route('imports.index') }}">Distributor files</a>@endcan
                        <a class="btn" href="{{ route('customers.index', ['distributor' => 0]) }}">Show all customers</a>
                    </td></tr>
                @endforelse
                </tbody>
                @if ($customers->count())
                    <tfoot>
                    <tr class="font-bold">
                        @if ($canAssign)<td></td>@endif
                        <td colspan="2">Total, {{ $period->format('F Y') }} · {{ fmt_num($customers->total()) }} customers</td>
                        <td class="r">{{ fmt_num($totals->units) }}</td><td class="r">{{ fmt_num($totals->bonus) }}</td><td class="r">{{ fmt_num($totals->value) }}</td>
                        <td colspan="3" class="text-[13px] font-normal text-muted">From the distributors’ files, for checking only. Not part of stock or incentive.</td>
                    </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        {{ $customers->links() }}
        <p class="text-[13px] text-muted">Customers are matched month to month by the distributor’s customer code, or by name and area where the file prints no codes. Each customer belongs to one medical rep, who sees its sales. Incentive is earned on invoices, by the medical rep chosen on each.</p>
    </section>
</x-layouts.app>
