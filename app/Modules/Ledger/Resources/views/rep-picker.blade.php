@php
    $month = ['period' => $period->format('Y-m')];
@endphp
<x-layouts.app title="Medical rep ledger">
    <x-page-header title="Medical rep ledger" sub="Choose a rep to review their customers, collections and sales.">
        <a class="btn" href="{{ route('ledger.index', $month) }}">Accounts ledger</a>
        <a class="btn" href="{{ route('ledger.direct', $month) }}">All direct activity</a>
    </x-page-header>
    <form method="get" action="{{ route('ledger.direct') }}" class="card flex-wrap sm:flex-row sm:items-end">
        <input type="hidden" name="period" value="{{ $month['period'] }}">
        <div class="min-w-0 flex-1">
            <label for="pick-rep" class="label">Medical rep</label>
            <select id="pick-rep" name="rep" class="field mt-1" data-search required>
                <option value="">Choose a medical rep</option>
                @foreach ($reps as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
                <option value="0">Unassigned</option>
            </select>
        </div>
        <button class="btn btn-primary">Open rep ledger</button>
    </form>
    <section class="card" aria-labelledby="rep-owing">
        <h2 class="card-title" id="rep-owing">Unpaid direct invoices through {{ $range->to->format('j M Y') }}</h2>
        <p class="m-0 text-sm text-muted">Includes earlier months. Only receipts matched to a rep’s invoices reduce their amount due.</p>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($shares->filter(fn ($amount) => $amount > 0)->sortDesc() as $id => $amount)
                <a class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line p-4 hover:bg-soft" href="{{ route('ledger.direct', $month + ['rep'=>$id]) }}">
                    <span class="font-bold wrap-anywhere">{{ $reps->get($id, 'Unassigned') }}</span>
                    <b class="tabular-nums">{{ fmt_rs($amount / 100, 2) }}</b>
                </a>
            @empty
                <p class="col-span-full text-muted">No unpaid direct invoices. You can still open a rep’s ledger above.</p>
            @endforelse
        </div>
    </section>
</x-layouts.app>
