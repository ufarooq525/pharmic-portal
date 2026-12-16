@php
    $p = $period;
    $state = function ($c) use ($p) {
        if ($c->last_seen->gte($p)) return $c->first_seen->equalTo($p) ? ['New this month', 'info'] : ['Bought this month', 'ok'];
        if ($c->last_seen->gte($p->subMonths(2))) return ['No purchase', 'mute'];
        return ['Inactive', 'bad'];
    };
@endphp
<x-layouts.app title="Customers" description="Customer register: distributors' customers from their monthly files, and your own direct customers.">
    <x-page-header title="Customers" sub="Distributor customers appear when you confirm a file. Add customers you invoice yourself here.">
        @if ($canAddDirect && ! $addingDirect && ! $editingDirect)
            <a href="{{ route('customers.index', ['add' => 'direct']) }}#direct-form" data-drawer="#direct-form" class="btn btn-primary"><x-icon name="plus" :size="16" /> Add direct customer</a>
        @endif
    </x-page-header>

    @if ($canAddDirect)
        @php($dc = $editingDirect)
        @php($dcReps = $dc ? $dc->medicalReps->pluck('id')->values() : collect())
        <section id="direct-form" class="card" aria-labelledby="dc-h" @unless ($addingDirect || $dc) data-drawer-source @endunless>
            <h2 id="dc-h" class="card-title">{{ $dc ? 'Edit '.$dc->name : 'Add a direct customer' }}</h2>
            <p class="m-0 text-[13px] text-muted">Direct customers have their own ledger. Their invoices count in reports and towards the rep’s incentive.</p>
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
                    <select id="dc-rep1" name="rep_1" class="field">
                        <option value="">No rep yet</option>
                        @foreach ($reps as $r)
                            <option value="{{ $r->id }}" @selected((int) old('rep_1', $dcReps[0] ?? 0) === $r->id)>{{ $r->name }} · {{ $r->territory->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="dc-rep2" class="label">Second rep, sharing 50/50 (optional)</label>
                    <select id="dc-rep2" name="rep_2" class="field">
                        <option value="">No second rep</option>
                        @foreach ($reps as $r)
                            <option value="{{ $r->id }}" @selected((int) old('rep_2', $dcReps[1] ?? 0) === $r->id)>{{ $r->name }} · {{ $r->territory->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="dc-code" class="label">Your customer code (optional)</label>
                    <input id="dc-code" name="code" maxlength="30" value="{{ old('code', $dc?->code) }}" class="field">
                </div>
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

    <section class="card flex flex-col gap-4" aria-label="Customers" data-select-scope>
        <form method="get" class="flex flex-wrap items-end gap-3">
            <x-keep-page-size />
            <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="flex min-w-60 flex-1 flex-col gap-1.5">
                <label for="q" class="label">Find a customer</label>
                <input id="q" name="q" type="search" value="{{ $search }}" placeholder="Name, area or customer code" class="field">
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="distributor" class="label">Distributor</label>
                <select id="distributor" name="distributor" class="field w-auto" data-autosubmit>
                    <option value="">All distributors</option>
                    @foreach ($distributors as $d)
                        <option value="{{ $d->id }}" @selected($distributorId === $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
            </div>
            <noscript><button class="btn">Search</button></noscript>
            @if ($search || $distributorId)
                <a class="btn" href="{{ route('customers.index', ['period' => $period->format('Y-m'), 'status' => $status]) }}">Clear search</a>
            @endif
        </form>

        <nav class="tabs" aria-label="Customer status">
            @foreach ($statuses as $key => $label)
                <a href="{{ request()->fullUrlWithQuery(['status' => $key, 'page' => null]) }}" class="tab" @if ($status === $key) aria-current="page" @endif>{{ $label }} · {{ $counts[$key] }}</a>
            @endforeach
        </nav>

        @if ($canAssign && $customers->count())
            {{-- Tick customers, choose a rep once, assign to all of them --}}
            <form id="bulk-reps" method="post" action="{{ route('customers.reps.bulk') }}" data-ajax class="flex flex-wrap items-center gap-2 rounded-2xl bg-sunk px-3.5 py-2.5" aria-label="Assign a rep to the ticked customers">
                @csrf @method('put')
                <span class="min-w-28 text-[13px] font-bold" data-selected-count data-empty="Tick customers" aria-live="polite">Tick customers</span>
                <label for="bulk-rep1" class="sr-only">Rep for the ticked customers</label>
                <select id="bulk-rep1" name="rep_1" required class="field min-h-9 w-auto py-1 text-[13px]">
                    <option value="">Choose a rep…</option>
                    @foreach ($reps as $r)
                        <option value="{{ $r->id }}">{{ $r->name }} · {{ $r->territory->name }}</option>
                    @endforeach
                </select>
                <label for="bulk-rep2" class="sr-only">Second rep, sharing 50/50</label>
                <select id="bulk-rep2" name="rep_2" class="field min-h-9 w-auto py-1 text-[13px]">
                    <option value="">No second rep</option>
                    @foreach ($reps as $r)
                        <option value="{{ $r->id }}">+ {{ $r->name }} (50/50)</option>
                    @endforeach
                </select>
                <button class="btn btn-primary btn-sm" data-needs-selection disabled>Assign</button>
            </form>
        @endif

        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    @if ($canAssign)<th scope="col" class="w-10"><label class="sr-only" for="select-all">Tick every customer on this page</label><input id="select-all" type="checkbox" class="size-4 accent-[var(--sky-accent)]" data-select-all></th>@endif
                    <th scope="col">Customer</th><th scope="col">Distributor</th><th scope="col" class="r">{{ $period->format('M') }} units</th><th scope="col" class="r">{{ $period->format('M') }} value</th>
                    <th scope="col">Last bought</th><th scope="col">Status</th><th scope="col">Medical rep</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($customers as $c)
                    @php([$label, $tone] = $state($c))
                    <tr>
                        @if ($canAssign)<td><label class="sr-only" for="pick-{{ $c->id }}">Tick {{ $c->name }}</label><input id="pick-{{ $c->id }}" type="checkbox" name="customers[]" value="{{ $c->id }}" form="bulk-reps" class="size-4 accent-[var(--sky-accent)]" data-select-row></td>@endif
                        <td><span class="block font-bold">{{ $c->name }}</span><span class="text-[12px] text-muted">{{ $c->code ? 'Code '.$c->code.' · ' : '' }}{{ $c->area ?: 'No area' }}</span></td>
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
                                    @if ($canAddDirect)
                                        <a href="{{ route('customers.index', ['period' => $period->format('Y-m'), 'edit_direct' => $c->id]) }}">Edit</a>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td class="r">{{ $c->month_units !== null ? fmt_num($c->month_units) : '–' }}</td>
                        <td class="r">{{ $c->month_value !== null ? fmt_rs($c->month_value) : '–' }}</td>
                        <td class="whitespace-nowrap">{{ $c->last_seen->format('M Y') }}</td>
                        <td><x-chip :tone="$tone">{{ $label }}</x-chip></td>
                        <td>
                            @if ($canAssign)
                                {{-- Saves as soon as a rep is picked; a second rep (50/50) sits behind "+ 2nd rep" --}}
                                <form method="post" action="{{ route('customers.reps', $c) }}" data-ajax class="flex flex-wrap items-center gap-1.5">
                                    @csrf @method('put')
                                    @php($current = $c->medicalReps->pluck('id')->values())
                                    @foreach ([1, 2] as $slot)
                                        <label for="rep{{ $slot }}-{{ $c->id }}" class="sr-only">{{ $slot === 1 ? 'Medical rep' : 'Second rep (50/50)' }} for {{ $c->name }}</label>
                                        <select id="rep{{ $slot }}-{{ $c->id }}" name="rep_{{ $slot }}" data-autosubmit @if ($slot === 2 && ! isset($current[1])) hidden @endif
                                                class="field min-h-9 w-auto max-w-48 py-1 text-[13px] {{ $slot === 1 && $current->isEmpty() ? 'border-warn' : '' }}">
                                            <option value="">{{ $slot === 1 ? 'No rep' : 'No second rep' }}</option>
                                            @foreach ($reps as $r)
                                                <option value="{{ $r->id }}" @selected(($current[$slot - 1] ?? null) === $r->id)>{{ $r->name }} · {{ $r->territory->name }}</option>
                                            @endforeach
                                        </select>
                                    @endforeach
                                    @if (isset($current[0]) && ! isset($current[1]))
                                        <button type="button" class="link-btn text-[12px]" data-reveal="#rep2-{{ $c->id }}">+ 2nd rep</button>
                                    @endif
                                    <noscript><button class="btn btn-sm">Save</button></noscript>
                                </form>
                            @else
                                {{ $c->medicalReps->map(fn ($r) => $r->name.($r->pivot->share_percent < 100 ? ' ('.$r->pivot->share_percent.'%)' : ''))->join(', ') ?: 'Not assigned' }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $canAssign ? 8 : 7 }}"><x-empty>No customers match. Customers appear here once a distributor file is confirmed, or when you add a direct customer.</x-empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $customers->links() }}
        <p class="text-[12px] text-muted">Customers are matched month to month by the distributor’s customer code, or by name and area where the file prints no codes. Two reps on one customer share its sales and incentive 50/50.</p>
    </section>
</x-layouts.app>
