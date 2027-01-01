@php
    $month = ['period'=>$period->format('Y-m')];
    $csv = $all ? route('suppliers.all', ['from'=>$from,'to'=>$to,'export'=>1]) : ($supplier ? route('suppliers.index', [$supplier,'from'=>$from,'to'=>$to,'export'=>1]) : '');
    // Column positions in the statement table: the All suppliers view adds Supplier first.
    $fixPayments = ! $all && auth()->user()->can('ledger.remove');
    $shift = $all ? 1 : 0;
@endphp
<x-layouts.app title="Supplier ledger">
    <x-page-header title="Supplier ledger" sub="Stock received adds to what we owe. Payments reduce it. Brackets show an advance.">
        <a class="btn" href="{{ route('ledger.index',$month) }}">Customer & distributor accounts</a>
        @can('stock.receive')
            <a class="btn" href="{{ route('inventory.index',$month+['supplier_account_id'=>$supplier?->id]) }}#receive" data-drawer="#receive">Receive stock</a>
        @endcan
        @if($csv)
            <x-print-export :export="$csv" />
        @endif
    </x-page-header>
    @can('stock.receive')
        <details class="card no-print py-3" @if($suppliers->isEmpty() || session()->hasOldInput('name')) open @endif>
            <summary class="font-bold cursor-pointer">Add supplier</summary>
            <form class="mt-3 flex flex-wrap items-end gap-3" method="post" action="{{ route('suppliers.store',$month) }}">
                @csrf
                <label class="grid gap-1 max-sm:w-full">Company name<input class="field" name="name" value="{{ old('name') }}" maxlength="150" required></label>
                @can('months.openings')
                    <label class="grid gap-1 max-sm:w-full">Opening amount (Rs)<input class="field num" type="number" inputmode="decimal" placeholder="0.00" min="0" step="0.01" name="opening_balance" value="{{ old('opening_balance') }}"></label>
                    <label class="grid gap-1 max-sm:w-full">Opening type<select class="field" name="direction"><option value="due">We owe them</option><option value="advance" @selected(old('direction')==='advance')>We paid in advance</option></select></label>
                    <label class="grid gap-1 max-sm:w-full">Opening date<input class="field" type="date" name="opening_on" max="{{ today()->toDateString() }}" value="{{ old('opening_on') }}"></label>
                @endcan
                <button class="btn btn-primary">Add supplier</button>
            </form>
        </details>
    @endcan
    @if($suppliers->isNotEmpty())
        <form method="get" action="{{ route('suppliers.index') }}" class="card no-print">
            <input type="hidden" name="period" value="{{ $month['period'] }}">
            <div class="grid grid-cols-2 items-end gap-3 lg:flex lg:flex-wrap">
                <label class="col-span-2 grid min-w-0 gap-1 lg:flex-1 lg:min-w-52">Supplier
                    <select class="field w-full" name="statement" data-search>
                        <option value="all" @selected($all)>All suppliers</option>
                        @foreach($suppliers as $item)
                            <option value="{{ $item->id }}" @selected($supplier?->is($item))>{{ $item->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid min-w-0 gap-1">From<input name="from" type="date" class="field" value="{{ $from }}" required></label>
                <label class="grid min-w-0 gap-1">To<input name="to" type="date" class="field" value="{{ $to }}" required></label>
                <button class="btn btn-primary">Apply dates</button>
                <a class="btn" href="{{ $all ? route('suppliers.all',$month) : route('suppliers.index',[$supplier]+$month) }}">Working month</a>
            </div>
        </form>
        <details class="card py-3" @if($all || request()->boolean('print')) open @endif>
            <summary class="cursor-pointer font-bold">All supplier balances · {{ \Carbon\CarbonImmutable::parse($to)->format('j M Y') }}</summary>
            <div class="mt-3 grid grid-cols-2 gap-3 max-[359px]:grid-cols-1 lg:grid-cols-3">
                <x-kpi label="We owe suppliers" :value="'Rs '.$overall['owed']" note="total outstanding, all suppliers" />
                <x-kpi label="Paid in advance" :value="'Rs '.$overall['advance']" note="suppliers we paid ahead" />
                <x-kpi label="Owed to us by the market" :value="'Rs '.$overall['market']" note="customers and distributors" />
            </div>
            @unless($all)
                <div class="table-wrap">
                    <table class="data" data-cards="1 2">
                        <thead><tr><th scope="col">Supplier</th><th scope="col" class="r">Balance</th></tr></thead>
                        <tbody>
                        @foreach($suppliers as $item)
                            <tr>
                                <td><a href="{{ route('suppliers.index',[$item,'from'=>$from,'to'=>$to]+$month) }}">{{ $item->name }}</a></td>
                                <td class="r">{{ \App\Modules\Ledger\Repositories\SupplierLedger::money($balances[$item->id]) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td>Net total</td><td class="r">{{ \App\Modules\Ledger\Repositories\SupplierLedger::money(array_sum($balances)) }}</td></tr></tfoot>
                    </table>
                </div>
            @endunless
            <p class="m-0 text-[13px] text-muted">Brackets show an advance. Owed to us adds up every customer and distributor balance still due on the same date. The <a href="{{ route('ledger.index',$month) }}">accounts ledger</a> shows each one.</p>
        </details>
        <section class="card gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="card-title">{{ $all ? 'All suppliers' : $supplier->name }} · Account statement</h2>
                @unless($all)
                    <a class="btn btn-sm no-print" href="{{ route('suppliers.all',compact('from','to')+$month) }}">All suppliers</a>
                @endunless
            </div>
            <p class="m-0 text-sm text-muted">{{ \Carbon\CarbonImmutable::parse($from)->format('j M Y') }} – {{ \Carbon\CarbonImmutable::parse($to)->format('j M Y') }}</p>
            <div class="grid grid-cols-2 gap-3 max-[359px]:grid-cols-1 lg:grid-cols-4">
                <x-kpi label="Opening" :value="'Rs '.$opening" />
                <x-kpi label="Stock received" :value="'Rs '.$debit" />
                <x-kpi label="Paid to supplier" :value="'Rs '.$credit" />
                <x-kpi label="Closing balance" :value="'Rs '.$closing" />
            </div>
            @if($all)
                <div class="table-wrap">
                    <table class="data" data-cards="1 5 2 3 4">
                        <thead><tr><th scope="col">Supplier</th><th scope="col" class="r">Opening</th><th scope="col" class="r">Stock received</th><th scope="col" class="r">Paid to supplier</th><th scope="col" class="r">Closing balance</th></tr></thead>
                        <tbody>
                        @foreach($summary as $line)
                            <tr>
                                <td><a href="{{ route('suppliers.index',[$line['supplier'],'from'=>$from,'to'=>$to]+$month) }}">{{ $line['supplier']->name }}</a></td>
                                <td class="r">{{ $line['opening'] }}</td><td class="r">{{ $line['debit'] }}</td><td class="r">{{ $line['credit'] }}</td><td class="r font-bold">{{ $line['closing'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td>Total</td><td class="r">{{ $opening }}</td><td class="r">{{ $debit }}</td><td class="r">{{ $credit }}</td><td class="r">{{ $closing }}</td></tr></tfoot>
                    </table>
                </div>
                <h3 class="m-0 text-base font-bold">Deliveries and payments, all suppliers</h3>
            @endif
            @can('ledger.record')
                @unless($all)
                <details class="fold no-print" @if(old('amount')) open @endif>
                    <summary class="font-bold cursor-pointer">Record supplier payment · {{ $supplier->name }}</summary>
                    <form class="mt-3 flex flex-wrap gap-3 items-end" method="post" action="{{ route('suppliers.pay',$supplier) }}">
                        @csrf
                        <x-transaction-date id="supplier-paid" name="paid_on" label="Date paid" :period="$period" />
                        <label class="grid gap-1 max-sm:w-full">Paid (Rs)<input class="field num" type="number" inputmode="decimal" placeholder="0.00" min="0.01" step="0.01" name="amount" value="{{ old('amount') }}" required></label>
                        <label class="grid gap-1 max-sm:w-full">Reference (optional)<input class="field" name="reference" maxlength="100" value="{{ old('reference') }}"></label>
                        <button class="btn btn-primary">Save payment</button>
                    </form>
                </details>
                @endunless
            @endcan
            @if($rows)
                {{-- A payment entered wrongly can be corrected or removed (same permission as removing a customer payment). --}}
                <div class="table-wrap">
                    <table class="data" data-cards="{{ $all ? '1 3 9 2 4 5 6 7 8 10' : '2 8 1 3 4 5 6 7 9'.($fixPayments ? ' 10' : '') }}">
                        <thead><tr>@foreach($headings as $key=>$heading)<th @class(['r'=>$key>=3+$shift && $key<=7+$shift])>{{ $heading }}</th>@endforeach
                            @if($fixPayments)<th class="sticky-end no-print"><span class="sr-only">Correct</span></th>@endif</tr></thead>
                        <tbody>
                        @foreach($rows as $i => $row)
                            <tr>@foreach($row as $key=>$value)<td @class(['r'=>$key>=3+$shift && $key<=7+$shift,'font-bold'=>$key===7+$shift])>{{ $value }}</td>@endforeach
                                @if($fixPayments)
                                    <td class="sticky-end no-print whitespace-nowrap text-right">
                                        @if($p = $payments[$i] ?? null)
                                            <button type="button" popovertarget="pay-{{ $p['id'] }}" class="btn btn-sm" aria-label="Correct payment #{{ $p['id'] }}">Edit</button>
                                            <div id="pay-{{ $p['id'] }}" popover class="m-auto w-[min(520px,calc(100vw-32px))] whitespace-normal rounded-2xl border border-line bg-surface p-5 text-left shadow-lg backdrop:bg-ink/20">
                                                <div class="mb-3 flex items-start justify-between gap-3">
                                                    <h3 class="m-0 text-[15px] font-bold">Correct payment #{{ $p['id'] }} · {{ $supplier->name }}</h3>
                                                    <button type="button" popovertarget="pay-{{ $p['id'] }}" popovertargetaction="hide" class="btn btn-sm">Close</button>
                                                </div>
                                                <form method="post" action="{{ route('suppliers.payments.update', [$supplier, $p['id']]) }}" class="flex flex-wrap items-end gap-3">
                                                    @csrf @method('put')
                                                    <label class="grid gap-1 max-sm:w-full">Date paid<input class="field" type="date" name="paid_on" value="{{ $p['paid_on'] }}" max="{{ today()->toDateString() }}" required></label>
                                                    <label class="grid gap-1 max-sm:w-full">Paid (Rs)<input class="field num" type="number" inputmode="decimal" placeholder="0.00" min="0.01" step="0.01" name="amount" value="{{ $p['amount'] }}" required></label>
                                                    <label class="grid gap-1 max-sm:w-full">Reference (optional)<input class="field" name="reference" maxlength="100" value="{{ $p['reference'] }}"></label>
                                                    <button class="btn btn-primary">Save correction</button>
                                                </form>
                                                <form method="post" action="{{ route('suppliers.payments.destroy', [$supplier, $p['id']]) }}" class="mt-3"
                                                      data-confirm="Remove payment #{{ $p['id'] }} of Rs {{ number_format($p['amount'], 2) }} to {{ $supplier->name }}? The balance goes back up by this amount. The activity log keeps a record.">
                                                    @csrf @method('delete')
                                                    <button class="btn btn-sm text-bad">Remove this payment</button>
                                                </form>
                                                <p class="m-0 mt-3 text-[13px] text-muted">Every correction is kept in the activity log with the old and new date, amount and reference. A payment in a closed month can’t change.</p>
                                            </div>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-muted">No linked deliveries or payments for these dates. Check Stock received for unlinked receipts.</p>
            @endif
        </section>
    @else
        <p class="card">No supplier accounts yet. Add the company that supplies your stock to start its statement.</p>
    @endif
</x-layouts.app>
