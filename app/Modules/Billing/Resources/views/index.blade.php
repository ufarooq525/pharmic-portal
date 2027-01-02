@php
    use App\Modules\Billing\Enums\InvoiceKind;
    use App\Modules\Billing\Enums\InvoiceStatus;
    $q = ['period' => $period->format('Y-m')];
    $preview = session('invoice_preview');
    // One line to start; the next appears when the last one gets a product (M2). A duplicate starts with its lines.
    // Numbered 0, 1, 2… in the order typed: the server numbers lines the same way, so "Line 3" is this third row.
    $oldLines = old('lines') ? array_replace(array_fill(0, max(array_keys(old('lines'))) + 1, []), old('lines')) : ($duplicate ? $duplicate->lines->map(fn ($l) => [
        'product_id' => $l->product_id, 'units' => (float) $l->units ?: '', 'bonus' => (float) $l->bonus ?: '', 'bonus_price' => (float) $l->bonus_price ?: '',
        // A line's own % only when it differs from the invoice's.
        'discount_percent' => $l->discount_percent != $duplicate->discount_percent ? $l->discount_percent : '',
    ] + ($correcting ? $l->only(['batch_number', 'expiry_date']) : []))->all() : [[]]);
    $kinds = array_merge($canIssue ? InvoiceKind::issuable() : [], $canTransferOut ? [InvoiceKind::TransferOut] : []);
    $chosenKind = InvoiceKind::tryFrom((string) old('kind', $kind->value));
    $chosenKind = in_array($chosenKind, $kinds, true) ? $chosenKind : ($kinds[0] ?? InvoiceKind::Invoice);
    if ($correcting) {
        $kinds = [$chosenKind = InvoiceKind::Invoice];
        $chosenAccount = $correcting->account();
    }
    $isTransfer = $chosenKind === InvoiceKind::TransferOut;
    $kindHelp = [
        InvoiceKind::Invoice->value => 'An invoice takes stock out and charges the account.',
        InvoiceKind::ReturnInvoice->value => 'A return brings stock back and credits the account.',
        InvoiceKind::TransferOut->value => 'A transfer removes expired, old or damaged stock without billing an account. A reason is required.',
    ];
    $chosenAccount = old('account', $duplicate ? ($duplicate->customer_id ? 'c:'.$duplicate->customer_id : 'd:'.$duplicate->distributor_id) : ($filter?->key() ?? ($accounts->count() === 1 ? $accounts->first()->key() : null)));
    $accountId = (int) substr((string) $chosenAccount, 2);
    $defaultRep = str_starts_with((string) $chosenAccount, 'c:') ? ($customerReps[$accountId] ?? '') : ($lastReps[$accountId] ?? '');
    $chosenRep = old('medical_rep', $duplicate ? ($duplicate->medical_rep_id ?? ($duplicate->lines->contains('rep_source', 'product') ? 'auto' : 'none')) : $defaultRep);
    $distributorAccounts = $accounts->reject->isDirectCustomer();
    $directAccounts = $accounts->filter->isDirectCustomer();
    $creating = $duplicate || request()->boolean('new') || $preview || old('kind') !== null || (! $issued && request()->filled('kind'));
@endphp
<x-layouts.app title="Invoices" description="Invoices and return invoices to distributors and direct customers, with sales tax and withholding tax. Stock and the ledger follow them.">
    <x-page-header title="Invoices" :sub="$period->format('F Y').' · Invoices, returns and credit notes'">
        @if ($canIssue && ! $correcting)
            <a class="btn" data-no-soft href="{{ asset('offline/index.html') }}">Offline work</a>
        @endif
        @if ($correcting)
            <a class="btn" href="{{ route('invoices.index', $q) }}">Exit correction</a>
        @elseif ($canTransferOut)
            <a class="btn" data-start-bill="transfer_out" href="{{ route('invoices.index', $q + ['kind' => 'transfer_out']) }}#new-invoice">Transfer out</a>
        @endif
        @if ($canIssue && ! $correcting)
            <a class="btn" data-start-bill="return" href="{{ route('invoices.index', $q + ['kind' => 'return', 'account' => $filter?->key()]) }}#new-invoice">New return</a>
            <a class="btn btn-primary" data-start-bill="invoice" href="{{ route('invoices.index', $q + ['new' => 1, 'account' => $filter?->key()]) }}#new-invoice"><x-icon name="plus" :size="17" />New invoice</a>
        @endif
    </x-page-header>

    @include('billing::_register-tabs', ['dummy' => false])

    @if ($issued)
        <section class="card gap-3" aria-labelledby="issued-h">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-col">
                    <span class="label">{{ $issued->kind->label() }} issued</span>
                    <h2 id="issued-h" class="m-0 num text-[22px] font-extrabold">{{ $issued->number }}</h2>
                    <span class="text-muted">{{ $issued->billTo() }} · {{ $issued->issued_on->format('j M Y') }} · {{ fmt_rs($issued->total, 2) }} · Created {{ fmt_timestamp($issued->created_at) }}</span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('invoices.print', $issued) }}" target="_blank" rel="noopener" class="btn btn-primary"><x-icon name="printer" :size="16" /> Print</a>
                    @if ($canIssue && ! $issued->isTransferOut())
                        <a href="{{ route('invoices.index', $q + ['new' => 1, 'account' => $issued->customer_id ? 'c:'.$issued->customer_id : 'd:'.$issued->distributor_id]) }}#new-invoice" class="btn">New invoice for the same customer</a>
                    @endif
                    <a href="{{ route('invoices.index', $q) }}" class="btn">Done</a>
                    @unless ($issued->isTransferOut())
                        <a href="{{ whatsapp_url($issued->customer?->phone ?? $issued->distributor->phone, \App\Support\Company::get()->name." {$issued->kind->label()} {$issued->number}\nTo: {$issued->billTo()}\nDate: {$issued->issued_on->format('j M Y')}\nUnits ".fmt_num(abs($issued->units)).' + bonus '.fmt_num(abs($issued->bonus))."\nTotal: ".fmt_rs($issued->total, 2)) }}" target="_blank" rel="noopener" class="btn">Share on WhatsApp</a>
                    @endunless
                </div>
            </div>
        </section>
    @endif

    @if ($kinds !== [])
        @include('billing::_editor')
    @endif

    @if ($balances !== null)
        <dl class="billing-summary" aria-label="Monthly balances">
            @foreach ([
                ['receipt', 'Net invoices', fmt_rs($balances->sum('invoiced'), 2)],
                ['wallet', 'Payments received', fmt_rs($balances->sum('received'), 2)],
                ['book', 'Closing balance', fmt_rs($balances->sum('balance'), 2)],
                ['file-search', $search !== '' || $filter ? 'Matching documents' : 'Documents', fmt_num($month->total())],
            ] as [$icon, $label, $amount])
                <div><dt><i><x-icon :name="$icon" /></i>{{ $label }}</dt><dd>{{ $amount }}</dd></div>
            @endforeach
        </dl>
    @endif

    <section id="issued" class="billing-desk" aria-label="Invoice history">
        <div class="card bill-list">
            <form method="get" class="bill-lookup" aria-label="Find an invoice">
                <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                <label class="label col-span-full" for="bill-search">Invoice number or account</label>
                <div class="col-span-full flex min-w-0 gap-2">
                    <input class="field min-w-0 flex-1" id="bill-search" enterkeyhint="search" type="search" name="search" maxlength="100" value="{{ $search }}" placeholder="Find account or invoice">
                    <button class="btn">Search</button>
                </div>
                <label for="f-account" class="label">Account</label>
                <select id="f-account" name="account" class="field" data-autosubmit data-search>
                    <option value="">All accounts</option>
                    @foreach ($accounts as $a)
                        <option value="{{ $a->key() }}" @selected($filter?->key() === $a->key())>{{ $a->name() }}{{ $a->isDirectCustomer() ? ' (direct)' : '' }}</option>
                    @endforeach
                </select>
            </form>
            @if ($search !== '' || $filter)
                <div class="flex flex-wrap items-center justify-between gap-2 px-4 pb-3 text-sm text-muted">
                    <span>{{ $month->total() }} results · Balances cover the full month</span>
                    <a class="workspace-link" href="{{ route('invoices.index', $q) }}">Clear filters</a>
                </div>
            @endif
            <div class="bill-scroll">
                @forelse ($month as $inv)
                    <a class="bill-row" data-bill-row href="#document-{{ $inv->id }}" aria-controls="document-{{ $inv->id }}" @if ($loop->first) aria-current="true" @endif>
                        <span class="bill-avatar">{{ mb_strtoupper(mb_substr($inv->billTo(), 0, 1)) }}</span>
                        <span class="bill-name"><b>{{ $inv->billTo() }}</b><small>{{ $inv->number }} · {{ $inv->issued_on?->format('d-m-Y') }}</small><small>Created {{ fmt_timestamp($inv->created_at) }}</small></span>
                        @if (! $inv->isTransferOut() && $inv->lines->contains(fn ($line) => ! ($line->rep_source === null ? $inv->medical_rep_id : $line->credited_rep_id)) && $inv->kind === InvoiceKind::Invoice)<x-chip tone="warn">No MR</x-chip>@endif
                        <strong>{{ fmt_rs($inv->total, 2) }}</strong>
                        <x-chip :tone="$inv->status === InvoiceStatus::Cancelled ? 'mute' : $inv->kind->tone()">{{ $inv->status === InvoiceStatus::Cancelled ? 'Cancelled' : ($inv->kind === InvoiceKind::Invoice ? 'Issued' : $inv->kind->label()) }}</x-chip>
                    </a>
                @empty
                    <x-empty>{{ $search !== '' || $filter ? 'No matching documents.' : 'No invoices in '.$period->format('F Y').' yet.' }}</x-empty>
                    @if ($canIssue)
                        <a class="btn btn-primary m-3" data-start-bill="invoice" href="{{ route('invoices.index', $q + ['new' => 1, 'account' => $filter?->key()]) }}#new-invoice">Create invoice</a>
                    @endif
                @endforelse
            </div>
            {{ $month->links() }}
        </div>
        @foreach ($month as $inv)
            <article class="card bill-paper" id="document-{{ $inv->id }}" tabindex="-1" @if ($loop->first) data-selected @endif>
                <div class="flex items-center justify-between gap-2">
                    <span class="eyeline">{{ $inv->kind->label() }}</span>
                    <x-chip :tone="$inv->status->tone()">{{ $inv->status->label() }}</x-chip>
                </div>
                <h2 class="num text-2xl font-bold">{{ $inv->number }}</h2>
                <p class="text-sm text-muted">{{ \App\Support\Company::get()->name }} · {{ $inv->kind->label() }} date {{ $inv->issued_on?->format('d-m-Y') }}<br>Created {{ fmt_timestamp($inv->created_at) }}</p>
                <div class="border-t border-line pt-4"><b>{{ $inv->billTo() }}</b>
                    @unless ($inv->isTransferOut())
                    <small class="block text-muted">{{ $inv->customer && $inv->distributor?->is_direct ? 'Direct customer' : 'Distributor' }} · {{ $inv->repLabel() }}</small>
                    @endunless
                </div>
                @foreach ($inv->lines as $item)
                    <div class="bill-product">
                        <div><b>{{ $item->product_name }}</b>
                            @if ($item->rep_source)<small>{{ $item->creditedRep?->name ?? 'No medical rep' }}</small>@endif
                            <small>{{ fmt_num(abs($item->units)) }} × Rs {{ fmt_price($item->rate) }} @if ($item->bonus) · {{ fmt_num(abs($item->bonus)) }} bonus {{ $item->bonus_price ? "× ".fmt_rs($item->bonus_price, 2) : "free" }} @endif</small>
                        </div>
                        <b>{{ fmt_rs($item->value, 2) }}</b>
                    </div>
                @endforeach
                <dl class="bill-prices">
                    @include('billing::_discount', ['percent' => \App\Modules\Billing\Support\LineDiscount::shared($inv->lines, $inv->discount_percent), 'discount' => $inv->discount_amount, 'value' => $inv->value])
                    @foreach (['Sales tax' => $inv->sales_tax, 'Withholding tax' => $inv->withholding_tax, 'Total' => $inv->total] as $label => $amount)
                        <div><dt>{{ $label }}</dt><dd>{{ fmt_rs($amount, 2) }}</dd></div>
                    @endforeach
                </dl>
                @if ($inv->replaces)<p>Replaces {{ $inv->replaces->number }}</p>@endif
                @if ($inv->replacement)<p>Replaced by {{ $inv->replacement->number }}</p>@endif
                @if ($inv->reference)<span>Reference · {{ $inv->reference }}</span>@endif
                @if ($inv->note)<p class="text-muted">{{ $inv->note }}</p>@endif
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('invoices.print', $inv) }}" target="_blank" rel="noopener" class="btn btn-primary" aria-label="Print or save {{ $inv->number }} as PDF"><x-icon name="printer" :size="16" /> Print / PDF</a>
                    @if ($canIssue && $inv->kind === InvoiceKind::Invoice)
                        <a href="{{ route('invoices.index', $q + ['duplicate' => $inv->id]) }}#new-invoice" class="btn btn-sm">Duplicate</a>
                    @endif
                    @if (! $inv->isTransferOut() && auth()->user()->can('ledger.view'))
                        <a class="btn" href="{{ route('ledger.index', $q + ['account' => $inv->account(), 'year' => $period->year]) }}">Statement</a>
                    @endif
                    @if ($canIssue && $canCancel && $inv->kind === InvoiceKind::Invoice && $inv->status === InvoiceStatus::Issued && $inv->issued_on && ! \App\Modules\Sales\Support\MonthLock::isClosed($inv->period))
                        <a href="{{ route('invoices.index', $q + ['correct' => $inv->id]) }}#new-invoice" class="btn btn-sm">Correct invoice</a>
                    @elseif ($canIssue && $canCancel && $inv->kind === InvoiceKind::Invoice)
                        <span class="text-sm text-muted">Correction unavailable · {{ $inv->status !== InvoiceStatus::Issued ? 'already reversed' : (! $inv->issued_on ? 'missing original date' : 'month closed') }}</span>
                    @endif
                    @include('billing::_cancel')
                    <a class="workspace-link back-to-list" href="#issued">Back to list</a>
                </div>
            </article>
        @endforeach
    </section>
</x-layouts.app>
