<details class="no-print rounded-2xl border border-line bg-surface p-4">
    <summary class="cursor-pointer font-bold">{{ fmt_rs($unmatched->sum('free')/100, 2) }} available to match today · {{ $unmatched->count() }} {{ str('receipt')->plural($unmatched->count()) }}</summary>
    <p class="text-muted">These payments already reduced the account balance. Matching only shows which invoices they cover.</p>
    <div class="max-h-64 overflow-y-auto">
        @foreach ($unmatched as $id => $receipt)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line py-2">
                <span>Entry #{{ $id }} · {{ \Carbon\CarbonImmutable::parse($receipt['date'])->format('d-m-Y') }}</span>
                <b>{{ fmt_rs($receipt['free']/100,2) }}</b>
                @if ($open->isNotEmpty())
                    <a href="{{ route('ledger.index',$accountQuery + ['match'=>$id]) }}#match-form" class="btn btn-sm" data-drawer="#match-form">Match invoices</a>
                @endif
            </div>
        @endforeach
    </div>
    @if ($open->isEmpty())<p>No open invoices today. The payment remains on account.</p>@endif
</details>
@if (isset($unmatched[$matching]) && $open->isNotEmpty())
    <section id="match-form" class="card" data-drawer-source data-drawer-size="narrow">
        <h2 class="card-title">Match receipt #{{ $matching }}</h2>
        <form method="post" action="{{ route('ledger.payments.match',$matching) }}" class="grid min-w-0 gap-4">
            @csrf
            <input type="hidden" name="account" value="{{ $current->key() }}">
            <p class="m-0"><b>{{ $current->name() }} · {{ fmt_rs($unmatched[$matching]['free']/100,2) }}</b><br>
                The match takes effect today, {{ today()->format('d-m-Y') }}. No new payment will be recorded.</p>
            <input type="hidden" data-available value="{{ $unmatched[$matching]['free']/100 }}">
            @include('ledger::_allocation', ['existing'=>true])
            <button class="btn btn-primary">Match payment</button>
        </form>
    </section>
@endif
