@php
    $month = ['period' => $period->format('Y-m')];
    $context = $showChallans ? ['view' => 'challans', 'status' => $status] : [];
    $who = $salesman ? ['salesman' => $salesman->id] : [];
@endphp
<x-layouts.app title="Salesman cash" description="Cash each salesman collected, and the challans they hand in with it.">
    <x-page-header title="Salesman cash" sub="Cash stays with the salesman until the office marks the challan received. Excludes bank and cheque payments.">
        <a class="btn" href="{{ route('ledger.index', $month) }}">Customer & distributor accounts</a>
    </x-page-header>
    @if ($errors->any())
        <p role="alert" class="rounded-xl bg-bad-soft px-4 py-3 text-bad">{{ $errors->first() }}</p>
    @endif

    @if ($office)
        <details class="card" @if ((! $showChallans && ! request()->filled('salesman')) || ! $salesman) open @endif>
            <summary class="cursor-pointer font-bold">Cash in hand by salesman · All dates</summary>
            @if ($summary->isEmpty())
                <p class="text-muted">No cash payments have a collector yet. Choose who collected the cash when you record a payment.</p>
            @else
                <div class="table-wrap">
                    <table class="data" data-cards="1 5">
                        <thead><tr><th scope="col">Salesman</th><th scope="col" class="r">Collected</th><th scope="col" class="r">Not on a challan</th><th scope="col" class="r">On open challans</th><th scope="col" class="r">In hand</th></tr></thead>
                        <tbody>
                        @foreach ($summary as $row)
                            <tr>
                                <td><a class="font-bold text-accent" href="{{ route('ledger.cash', ['salesman' => $row->id] + $month + $context) }}" @if ($salesman?->id === $row->id) aria-current="page" @endif>{{ $row->name }}</a></td>
                                <td class="r">{{ fmt_num($row->collected, 2) }}</td>
                                <td class="r">{{ fmt_num($row->loose, 2) }}</td>
                                <td class="r">{{ fmt_num($row->open, 2) }}</td>
                                <td class="r font-bold">{{ fmt_num($row->in_hand, 2) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th scope="row">Total</th><td class="r">{{ fmt_num($summary->sum('collected'), 2) }}</td><td class="r">{{ fmt_num($summary->sum('loose'), 2) }}</td><td class="r">{{ fmt_num($summary->sum('open'), 2) }}</td><td class="r font-bold">{{ fmt_num($summary->sum('in_hand'), 2) }}</td></tr></tfoot>
                    </table>
                </div>
            @endif
        </details>
    @endif

    @if ($salesman)
        <div class="card gap-3 no-print">
            @if ($office && $summary->count() > 1)
                <form method="get" action="{{ route('ledger.cash') }}" class="flex flex-wrap items-end gap-2">
                    @foreach ($month + $context as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <label class="grid min-w-0 flex-1 gap-1">Salesman
                        <select class="field w-full" name="salesman" data-search>
                            @foreach ($summary as $row)
                                <option value="{{ $row->id }}" @selected($salesman->id === $row->id)>{{ $row->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="btn">Show</button>
                </form>
            @endif
            <nav class="tabs" aria-label="Salesman cash views">
                <a class="tab" @if (! $showChallans) aria-current="page" @endif href="{{ route('ledger.cash', $who + $month) }}">Cash ledger</a>
                <a class="tab" @if ($showChallans) aria-current="page" @endif href="{{ route('ledger.cash', $who + $month + ['view' => 'challans']) }}">Challans ({{ $waiting }} waiting)</a>
            </nav>
            @can('ledger.record')
                <form method="post" action="{{ route('ledger.cash.store') }}" class="flex flex-wrap items-end gap-3 rounded-xl bg-sunk p-3 no-print">
                    @csrf
                    <input type="hidden" name="salesman" value="{{ $salesman->id }}">
                    <label class="grid gap-1 max-sm:w-full">Challan date<input class="field" type="date" name="challan_date" max="{{ today()->toDateString() }}" value="{{ old('challan_date', today()->toDateString()) }}" required></label>
                    <button class="btn btn-primary" @disabled($loose <= 0)>Make cash challan</button>
                    <span class="min-w-48 flex-1 text-sm text-muted"><strong>{{ $salesman->name }}</strong> · {{ $loose > 0 ? fmt_rs($loose, 2).' collected and not on a challan yet. This is today’s total. The challan includes cash up to the chosen date.' : 'All collected cash is on a challan.' }}</span>
                </form>
            @endcan
        </div>

        @if (! $showChallans)
            <section class="card gap-4" aria-labelledby="cash-ledger-h">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="cash-ledger-h" class="card-title">{{ $salesman->name }} · Cash ledger · {{ $period->format('F Y') }}</h2>
                    <nav class="flex gap-2 no-print" aria-label="Month">
                        <a class="btn btn-sm" href="{{ route('ledger.cash', $who + ['period' => $period->subMonth()->format('Y-m')]) }}">← {{ $period->subMonth()->format('M Y') }}</a>
                        @if ($period->lt(today()->startOfMonth()))
                            <a class="btn btn-sm" href="{{ route('ledger.cash', $who + ['period' => $period->addMonth()->format('Y-m')]) }}">{{ $period->addMonth()->format('M Y') }} →</a>
                        @endif
                    </nav>
                </div>
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <x-kpi label="Opening" :value="fmt_rs($ledger['opening'], 2)" note="in hand at the start" />
                    <x-kpi label="Collected" :value="fmt_rs($ledger['rows']->sum('in'), 2)" note="cash this month" />
                    <x-kpi label="Handed in" :value="fmt_rs($ledger['rows']->sum('out'), 2)" note="challans received" />
                    <x-kpi label="Closing" :value="fmt_rs($ledger['closing'], 2)" note="still in hand" />
                </div>
                <div class="table-wrap">
                    <table class="data" data-cards="1 2 5">
                        <thead><tr><th scope="col">Date</th><th scope="col">Entry</th><th scope="col" class="r">Collected</th><th scope="col" class="r">Handed in</th><th scope="col" class="r">In hand</th></tr></thead>
                        <tbody>
                            <tr><td>{{ $period->startOfMonth()->format('d-m-Y') }}</td><td>Opening</td><td></td><td></td><td class="r">{{ fmt_num($ledger['opening'], 2) }}</td></tr>
                            @forelse ($ledger['rows'] as $row)
                                <tr>
                                    <td>{{ \Carbon\CarbonImmutable::parse($row->date)->format('d-m-Y') }}</td>
                                    <td>{{ $row->what }}<small class="block text-muted">{{ $row->detail }}</small></td>
                                    <td class="r">{{ $row->in ? fmt_num($row->in, 2) : '' }}</td>
                                    <td class="r">{{ $row->out ? fmt_num($row->out, 2) : '' }}</td>
                                    <td class="r font-bold">{{ fmt_num($row->balance, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><x-empty>No cash collected or handed in during {{ $period->format('F Y') }}.</x-empty></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
            <nav class="flex flex-wrap gap-2 no-print" aria-label="Challans across all dates">
                <a class="btn" href="{{ route('ledger.cash', $who + $month + ['view' => 'challans', 'status' => 'waiting']) }}">Waiting for the office ({{ $waiting }})</a>
                <a class="btn" href="{{ route('ledger.cash', $who + $month + ['view' => 'challans', 'status' => 'received']) }}">Received challans</a>
            </nav>
        @else
            <section class="card gap-3" aria-labelledby="challans-h">
                <h2 id="challans-h" class="card-title">{{ $salesman->name }} · Cash challans · All dates</h2>
                <nav class="tabs no-print" aria-label="Challan status">
                    @foreach (['all' => 'All', 'waiting' => 'Waiting for the office', 'received' => 'Received'] as $key => $label)
                        <a class="tab" @if ($status === $key) aria-current="page" @endif href="{{ route('ledger.cash', $who + $month + ['view' => 'challans', 'status' => $key]) }}">{{ $label }}</a>
                    @endforeach
                </nav>
                @if ($challans->isEmpty())
                    <p class="text-muted">{{ match ($status) { 'waiting' => 'No challans waiting for the office.', 'received' => 'No received challans yet.', default => 'No challans yet.' } }}</p>
                @else
                    <div class="table-wrap">
                        <table class="data" data-cards="1 2 3 4 5">
                            <thead><tr><th scope="col">Challan</th><th scope="col">Date</th><th scope="col" class="r">Amount</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                            <tbody>
                            @foreach ($challans as $challan)
                                <tr>
                                    <td class="font-bold">{{ $challan->number }}<small class="block font-normal text-muted">{{ $challan->payments_count }} {{ str('payment')->plural($challan->payments_count) }}</small></td>
                                    <td>{{ $challan->challan_date->format('d-m-Y') }}</td>
                                    <td class="r">{{ fmt_num($challan->amount, 2) }}</td>
                                    <td>
                                        @if ($challan->isReceived())
                                            <x-chip tone="ok">Received</x-chip><small class="block text-muted">{{ $challan->received_at->format('d-m-Y') }} · {{ $challan->receivedBy?->name }}</small>
                                        @else
                                            <x-chip tone="warn">Waiting for the office</x-chip>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        <div class="flex flex-wrap gap-2 sm:justify-end">
                                            <a class="btn btn-sm" target="_blank" rel="noopener" href="{{ route('ledger.cash.print', $challan) }}">Print</a>
                                            @unless ($challan->isReceived())
                                                @can('ledger.remove')
                                                    <form method="post" action="{{ route('ledger.cash.receive', $challan) }}" class="inline" data-confirm="Mark {{ $challan->number }} received? Count the cash first: {{ fmt_rs($challan->amount, 2) }}.">
                                                        @csrf
                                                        <button class="btn btn-sm btn-primary">Mark received</button>
                                                    </form>
                                                @endcan
                                                <form method="post" action="{{ route('ledger.cash.cancel', $challan) }}" class="inline" data-confirm="Cancel {{ $challan->number }}? Its payments go back to cash in hand.">
                                                    @csrf @method('delete')
                                                    <button class="btn btn-sm">Cancel</button>
                                                </form>
                                            @endunless
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $challans->links() }}
                @endif
            </section>
        @endif
    @elseif (! $office)
        <section class="card"><p class="text-muted">You have not collected any cash payments yet.</p></section>
    @endif
</x-layouts.app>
