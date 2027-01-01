@php
    $month = ['period'=>$period->format('Y-m')];
    $csv = $all ? route('suppliers.all', ['from'=>$from,'to'=>$to,'export'=>1]) : ($supplier ? route('suppliers.index', [$supplier,'from'=>$from,'to'=>$to,'export'=>1]) : '');
    // Column positions in the statement table: the All suppliers view adds Supplier first.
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
        <details class="card no-print" @if(!$supplier || old('name')) open @endif>
            <summary class="font-bold cursor-pointer">Add supplier</summary>
            <form class="mt-3 flex flex-wrap items-end gap-3" method="post" action="{{ route('suppliers.store',$month) }}">
                @csrf
                <label class="grid gap-1 max-sm:w-full">Company name<input class="field" name="name" value="{{ old('name') }}" maxlength="150" required></label>
                @can('months.openings')
                    <label class="grid gap-1 max-sm:w-full">Opening amount (Rs)<input class="field num" type="number" min="0" step="0.01" name="opening_balance" value="{{ old('opening_balance') }}"></label>
                    <label class="grid gap-1 max-sm:w-full">Opening type<select class="field" name="direction"><option value="due">We owe them</option><option value="advance" @selected(old('direction')==='advance')>We paid in advance</option></select></label>
                    <label class="grid gap-1 max-sm:w-full">Opening date<input class="field" type="date" name="opening_on" max="{{ today()->toDateString() }}" value="{{ old('opening_on') }}"></label>
                @endcan
                <button class="btn btn-primary">Add supplier</button>
            </form>
        </details>
    @endcan
    @if($suppliers->isNotEmpty())
        <section class="card gap-4" aria-labelledby="all-suppliers-h">
            <h2 id="all-suppliers-h" class="card-title">All suppliers · balance on {{ \Carbon\CarbonImmutable::parse($to)->format('j M Y') }}</h2>
            <div class="grid grid-cols-2 gap-3 max-[359px]:grid-cols-1 lg:grid-cols-3">
                <x-kpi label="We owe suppliers" :value="'Rs '.$overall['owed']" note="total outstanding, all suppliers" />
                <x-kpi label="Paid in advance" :value="'Rs '.$overall['advance']" note="suppliers we paid ahead" />
                <x-kpi label="Owed to us by the market" :value="'Rs '.$overall['market']" note="customers and distributors" />
            </div>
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
            <p class="m-0 text-[13px] text-muted">Brackets show an advance. Owed to us adds up every customer and distributor balance still due on the same date. The <a href="{{ route('ledger.index',$month) }}">accounts ledger</a> shows each one.</p>
        </section>
        <section class="card gap-4">
            <nav class="tabs no-print" aria-label="Suppliers">
                <a class="tab" @if($all) aria-current="page" @endif href="{{ route('suppliers.all',['from'=>$from,'to'=>$to]+$month) }}">All suppliers</a>
                @foreach($suppliers as $item)
                    <a class="tab" @if(! $all && $supplier->is($item)) aria-current="page" @endif href="{{ route('suppliers.index',[$item,'from'=>$from,'to'=>$to]+$month) }}">{{ $item->name }}</a>
                @endforeach
            </nav>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="card-title">{{ $all ? 'All suppliers' : $supplier->name }} · Account statement</h2>
                <form class="grid w-full grid-cols-2 items-end gap-2 no-print sm:flex sm:w-auto sm:flex-wrap" method="get" action="{{ $all ? route('suppliers.all') : route('suppliers.index',$supplier) }}">
                    <label class="grid min-w-0 gap-1">From<input name="from" type="date" class="field" value="{{ $from }}" required></label>
                    <label class="grid min-w-0 gap-1">To<input name="to" type="date" class="field" value="{{ $to }}" required></label>
                    <button class="btn">Apply dates</button>
                    <a class="btn" href="{{ $all ? route('suppliers.all',$month) : route('suppliers.index',[$supplier]+$month) }}">Working month</a>
                </form>
            </div>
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
                    <summary class="font-bold cursor-pointer">Record supplier payment</summary>
                    <form class="mt-3 flex flex-wrap gap-3 items-end" method="post" action="{{ route('suppliers.pay',$supplier) }}">
                        @csrf
                        <x-transaction-date id="supplier-paid" name="paid_on" label="Date paid" :period="$period" />
                        <label class="grid gap-1 max-sm:w-full">Paid (Rs)<input class="field num" type="number" min="0.01" step="0.01" name="amount" value="{{ old('amount') }}" required></label>
                        <label class="grid gap-1 max-sm:w-full">Reference<input class="field" name="reference" maxlength="100" value="{{ old('reference') }}"></label>
                        <button class="btn btn-primary">Save payment</button>
                    </form>
                </details>
                @endunless
            @endcan
            @if($rows)
                {{-- A payment entered wrongly can be corrected or removed (same permission as removing a customer payment). --}}
                @php($fixPayments = ! $all && auth()->user()->can('ledger.remove'))
                <div class="table-wrap">
                    <table class="data" data-cards="{{ $all ? '1 3 9 2 4 5 6 7 8 10' : '2 8 1 3 4 5 6 7 9' }}">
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
                                                    <label class="grid gap-1 max-sm:w-full">Paid (Rs)<input class="field num" type="number" min="0.01" step="0.01" name="amount" value="{{ $p['amount'] }}" required></label>
                                                    <label class="grid gap-1 max-sm:w-full">Reference<input class="field" name="reference" maxlength="100" value="{{ $p['reference'] }}"></label>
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
