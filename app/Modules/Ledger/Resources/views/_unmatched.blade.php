<details class="no-print rounded-2xl border border-line bg-surface px-4 text-sm">
    <summary class="cursor-pointer py-3 font-bold">{{ fmt_rs($unmatched->sum('free')/100, 2) }} {{ $open->isEmpty() ? 'on account today' : 'available to match today' }} · {{ $unmatched->count() }} {{ str('receipt')->plural($unmatched->count()) }}</summary>
    <p class="mt-0 text-muted">These payments already reduced today’s balance.
        @if ($open->isEmpty()) No open invoices today. The money stays on account.
        @else Matching links money to invoices without recording another payment. @endif
    </p>
    <div class="max-h-64 overflow-y-auto">
        @foreach ($unmatched as $id => $receipt)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line py-2">
                <span class="min-w-0 wrap-anywhere">Receipt #{{ $id }} · {{ \Carbon\CarbonImmutable::parse($receipt['date'])->format('d-m-Y') }}
                    @if ($receipt['reference'])<span class="block text-muted">{{ $receipt['reference'] }}</span>@endif
                </span>
                <b>{{ fmt_rs($receipt['free']/100,2) }}</b>
                @if ($open->isNotEmpty())
                    <a href="{{ route('ledger.index',$statementQuery + $rangeQuery + ['entry'=>$entry,'match'=>$id]) }}#match-form" class="btn btn-sm" data-drawer="#match-form">Match invoices<span class="sr-only"> for receipt #{{ $id }}</span></a>
                @endif
            </div>
        @endforeach
    </div>
</details>
@if (isset($unmatched[$matching]) && $open->isNotEmpty())
    <section id="match-form" class="card" data-drawer-source data-drawer-size="narrow">
        <h2 class="card-title">Match receipt #{{ $matching }}</h2>
        <form method="post" action="{{ route('ledger.payments.match',$matching) }}" class="grid min-w-0 gap-4">
            @csrf
            <input type="hidden" name="account" value="{{ $current->key() }}">
            <p class="m-0 wrap-anywhere"><b>{{ $current->name() }} · {{ fmt_rs($unmatched[$matching]['free']/100,2) }} available</b><br>
                Received {{ \Carbon\CarbonImmutable::parse($unmatched[$matching]['date'])->format('d-m-Y') }}
                @if ($unmatched[$matching]['reference']) · {{ $unmatched[$matching]['reference'] }} @endif<br>
                The match takes effect today, {{ today()->format('d-m-Y') }}. No new payment will be recorded.</p>
            <input type="hidden" data-available value="{{ $unmatched[$matching]['free']/100 }}">
            @include('ledger::_allocation', ['existing'=>true])
            <button class="btn btn-primary">Match payment</button>
        </form>
    </section>
@endif
