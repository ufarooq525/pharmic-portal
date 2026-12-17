@php
    $q = ['period' => $period->format('Y-m')];
    $dummy = true;
    $preview = session('dummy_preview');
    $creating = request()->boolean('new') || $preview || old('kind') === 'dummy';
@endphp
<x-layouts.app title="Dummy Invoices" description="Printable documents for reference only.">
    <x-page-header title="Dummy Invoices" :sub="$period->format('F Y').' · For reference only'">
        @if ($canIssue && ! $creating)
            <a class="btn btn-primary" href="{{ route('invoices.dummy.index', $q + ['new' => 1]) }}#new-invoice"><x-icon name="plus" :size="17" />New dummy invoice</a>
        @elseif ($creating)
            <a class="btn" href="{{ route('invoices.dummy.index', $q) }}">Close form</a>
        @endif
    </x-page-header>
    @include('billing::_register-tabs')
    @if ($number = session('saved_dummy'))
        <section role="status" class="card flex flex-wrap items-center justify-between gap-3">
            <strong>Saved {{ $number }} · Stock and balances are unchanged.</strong>
            <a class="btn btn-primary" target="_blank" rel="noopener" href="{{ route('invoices.dummy.print', $number) }}">Print / save PDF</a>
        </section>
    @endif
    @if ($canIssue && $creating)
        @include('billing::_editor', [
            'correcting' => null, 'duplicate' => null, 'isTransfer' => false, 'canAddDirect' => false,
            'distributorAccounts' => $accounts->reject->isDirectCustomer(), 'directAccounts' => $accounts->filter->isDirectCustomer(),
            'chosenAccount' => old('account', $accounts->count() === 1 ? $accounts->first()->key() : null),
            'oldLines' => old('lines') ? array_replace(array_fill(0, max(array_keys(old('lines'))) + 1, []), old('lines')) : [[]],
        ])
    @endif
    <section class="card gap-4" aria-label="Saved dummy invoices">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="card-title">Saved documents</h2>
                <p class="mt-1 text-sm text-muted">These documents do not affect stock, account balances, sales, tax reports or incentives.</p>
            </div>
            <form class="flex w-full items-center gap-2 sm:w-auto" method="get" action="{{ route('invoices.dummy.index') }}">
                <input type="hidden" name="period" value="{{ $q['period'] }}">
                <input type="search" class="field min-w-0" aria-label="Search dummy invoices" name="search" value="{{ $search }}" placeholder="Account, DMY or ref.">
                <button class="btn">Search</button>
            </form>
        </div>
        @forelse ($documents as $document)
            <article class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                <div class="min-w-0 w-full break-words sm:flex-1">
                    <b>{{ $document->bill_to }}</b>
                    <p class="text-sm text-muted">{{ $document->number }} · {{ $document->issued_on->format('d M Y') }}</p>
                    <small class="text-muted">Created {{ fmt_timestamp($document->created_at) }} @if ($document->reference) · {{ $document->reference }} @endif</small>
                </div>
                <div class="flex w-full flex-wrap items-center justify-between gap-3 sm:w-auto">
                    <b class="num">{{ fmt_rs($document->total, 2) }}</b>
                    <a class="btn" href="{{ route('invoices.dummy.print', $document) }}" target="_blank" rel="noopener" aria-label="Print {{ $document->number }} or save PDF"><x-icon name="printer" :size="16" />Print / PDF</a>
                </div>
            </article>
        @empty
            <div class="rounded-xl bg-sunk p-5 text-center">
                @if ($search !== '')
                    No matching dummy invoices. <a class="link-btn" href="{{ route('invoices.dummy.index', $q) }}">Clear search</a>
                @else
                    No dummy invoices saved for {{ $period->format('F Y') }}.
                @endif
            </div>
        @endforelse
        {{ $documents->links() }}
    </section>
</x-layouts.app>
