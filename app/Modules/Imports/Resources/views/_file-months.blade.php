<section class="card gap-3" aria-labelledby="sales-month">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="card-title" id="sales-month">Customer-wise sales · {{ $month }}</h2>
            @if ($imports->isEmpty())
                <p class="text-sm text-muted">No files are visible for {{ $month }}. Check the report dates before uploading again.</p>
            @else
                <p class="text-sm text-muted">{{ $confirmedFiles->count() }} confirmed · {{ $imports->count() - $confirmedFiles->count() }} to review · {{ $distributors->count() - $imports->count() }} not received</p>
            @endif
        </div>
    </div>
    @if ($confirmedFiles->isNotEmpty())
        <nav class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3" aria-label="Confirmed customer sales">
            @foreach ($distributors as $d)
                @if ($file = $confirmedFiles->get($d->id))
                    <a class="flex min-w-0 items-center justify-between gap-2 rounded-xl border border-line bg-sunk p-3 hover:bg-soft" href="{{ route('imports.show', [$file] + $q) }}">
                        <span class="min-w-0 break-words"><b>{{ $d->name }}</b>
                            <small class="block text-muted">{{ count($file->customers ?? []) }} customers · {{ fmt_num($file->parsed_units) }} units</small>
                            <span class="block text-sm font-bold text-accent-text">View customer sales</span>
                        </span>
                        <x-icon name="arrow" />
                    </a>
                @endif
            @endforeach
        </nav>
        <p class="text-sm text-muted">Confirmed files feed distributor customer sales and the rep incentive preview. Company turnover, company stock and ledger balances stay separate.</p>
    @endif
    @if ($otherMonths->isNotEmpty())
        <nav class="flex flex-wrap items-center gap-2" aria-label="Other sales months">
            <b class="mr-1 text-sm">Files in other months</b>
            @foreach ($otherMonths->take(3) as $row)
                @include('imports::_month-link')
            @endforeach
            @if ($otherMonths->count() > 3)
                <details class="w-full">
                    <summary class="cursor-pointer font-bold text-accent-text">More months</summary>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($otherMonths->skip(3) as $row)
                            @include('imports::_month-link')
                        @endforeach
                    </div>
                </details>
            @endif
        </nav>
    @endif
</section>
