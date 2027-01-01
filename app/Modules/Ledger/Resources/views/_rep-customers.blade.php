<div class="rep-ledger-summary" aria-label="Rep balances">
    <div class="rep-focus">
        <span>Due on direct invoices</span>
        <strong>{{ fmt_rs($share / 100, 2) }}</strong>
        <small>{{ $filtered ? 'Selected customers' : 'All direct customers' }} · {{ $range->to->format('j M Y') }}</small>
    </div>
    <div>
        <span>Unpaid invoices</span>
        <strong>{{ fmt_num($dueByCustomer->sum('invoices')) }}</strong>
        <small>Includes earlier months</small>
    </div>
    <div>
        <span>Customers owing</span>
        <strong>{{ $dueByCustomer->where('due', '>', 0)->count() }} of {{ $dueByCustomer->count() }}</strong>
        <small>Direct customers invoiced</small>
    </div>
</div>
@if ($repSales && ! $filtered)
    <a class="rep-sales-link flex" href="{{ route('ledger.direct', $context + ['view'=>'sales', 'outstanding'=>$outstanding ? 1 : null]) }}">
        <span>Total sales <b>{{ fmt_rs($repSales['total'], 2) }}</b></span>
        <span>Collected{{ $collector !== null ? ' by all collectors' : '' }} <b>{{ fmt_rs($repSales['collected'], 2) }}</b></span>
        <span>View sales for {{ $range->label() }} →</span>
    </a>
@endif

@php
    $customers = $outstanding ? $dueByCustomer->where('due', '>', 0) : $dueByCustomer;
@endphp
<section class="card gap-3" aria-labelledby="rep-due-h">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="rep-due-h" class="card-title">Due by customer · {{ $customers->count() }}</h2>
        <a class="btn btn-sm" href="{{ route('ledger.direct', $context + ['view'=>'customers', 'outstanding'=>$outstanding ? null : 1]) }}">{{ $outstanding ? 'Show all invoiced customers' : 'Show outstanding only' }}</a>
    </div>
    <p class="m-0 text-[13px] text-muted">Open a customer to see matched receipts and the running balance. Last payment shows the customer’s latest payment to us, even if it was for another rep.</p>
    @if ($customers->isNotEmpty())
        <div class="table-wrap">
            <table class="data" data-cards="1 2 3 4 5">
                <thead><tr><th scope="col">Customer</th><th scope="col" class="r">Unpaid invoices</th><th scope="col">Oldest unpaid</th><th scope="col">Last payment</th><th scope="col" class="r">Due (Rs)</th></tr></thead>
                <tbody>
                @foreach ($customers as $c)
                    <tr>
                        <td><a class="font-bold" href="{{ route('ledger.rep-customer', [$rep, $c->customer_id] + $month + $dates + $returnFilters) }}">{{ $c->name }}</a>
                            <small class="block text-muted">{{ $c->area }}</small></td>
                        <td class="r">{{ $c->invoices }}</td>
                        <td>@if ($c->oldest){{ \Carbon\CarbonImmutable::parse($c->oldest)->format('d-m-Y') }}
                            <small class="block text-muted">{{ (int) \Carbon\CarbonImmutable::parse($c->oldest)->diffInDays($range->to) }} days</small>@else — @endif</td>
                        <td>@if ($c->last_paid_on){{ \Carbon\CarbonImmutable::parse($c->last_paid_on)->format('d-m-Y') }}
                            <small class="block text-muted">{{ fmt_rs($c->last_paid / 100, 2) }}</small>@else <span class="text-muted">No payment yet</span> @endif</td>
                        <td class="r font-bold">{{ fmt_num($c->due / 100, 2) }}@if ($c->due == 0)<small class="block text-ok">Settled</small>@endif</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><td>Total</td><td class="r">{{ $customers->sum('invoices') }}</td><td></td><td></td><td class="r">{{ fmt_num($customers->sum('due') / 100, 2) }}</td></tr></tfoot>
            </table>
        </div>
    @elseif ($outstanding && $dueByCustomer->isNotEmpty())
        <x-empty>All matching customers are settled through {{ $range->to->format('d M Y') }}.</x-empty>
    @elseif ($filtered)
        <x-empty>No invoiced customers match these filters. Try another name or reset the filters.</x-empty>
    @else
        <x-empty>{{ $repLabel($rep) }} has no direct invoices through {{ $range->to->format('d M Y') }}.</x-empty>
    @endif
</section>
