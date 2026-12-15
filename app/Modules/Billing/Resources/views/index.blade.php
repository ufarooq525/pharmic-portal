@php
    use App\Modules\Billing\Enums\InvoiceKind;
    use App\Modules\Billing\Enums\InvoiceStatus;
    $q = ['period' => $period->format('Y-m')];
    $preview = session('invoice_preview');
    // One line to start; the next appears when the last one gets a product (M2). A duplicate starts with its lines.
    // Numbered 0, 1, 2… in the order typed: the server numbers lines the same way, so "Line 3" is this third row.
    $oldLines = old('lines') ? array_values(old('lines')) : ($duplicate ? $duplicate->lines->map(fn ($l) => ['product_id' => $l->product_id, 'units' => (float) $l->units ?: '', 'bonus' => (float) $l->bonus ?: '', 'bonus_price' => (float) $l->bonus_price ?: ''])->all() : [[]]);
    $kinds = array_merge($canIssue ? InvoiceKind::issuable() : [], $canTransferOut ? [InvoiceKind::TransferOut] : []);
    $chosenKind = InvoiceKind::tryFrom((string) old('kind', $kind->value));
    $chosenKind = in_array($chosenKind, $kinds, true) ? $chosenKind : ($kinds[0] ?? InvoiceKind::Invoice);
    $isTransfer = $chosenKind === InvoiceKind::TransferOut;
    $kindHelp = [
        InvoiceKind::Invoice->value => 'Goods going out: stock out, account charged',
        InvoiceKind::ReturnInvoice->value => 'Goods coming back: stock in, account credited',
        InvoiceKind::TransferOut->value => 'Expired, old or damaged: stock out, no account or tax',
    ];
    $chosenAccount = old('account', $duplicate ? ($duplicate->customer_id ? 'c:'.$duplicate->customer_id : 'd:'.$duplicate->distributor_id) : $filter?->key());
    $chosenRep = old('medical_rep', $duplicate?->medical_rep_id ? (string) $duplicate->medical_rep_id : (str_starts_with((string) $chosenAccount, 'd:') ? (string) ($lastReps[(int) substr($chosenAccount, 2)] ?? '') : ''));
    $distributorAccounts = $accounts->reject->isDirectCustomer();
    $directAccounts = $accounts->filter->isDirectCustomer();
@endphp
<x-layouts.app title="Invoices" description="Invoices and return invoices to distributors and direct customers, with sales tax and withholding tax. Stock and the ledger follow them.">
    <x-page-header title="Invoices" sub="Invoice a distributor or one of your own customers when goods go out; issue a return invoice when goods come back; transfer out stock that is expired, old or damaged. Stock and the ledger update straight away." />

    @if ($issued)
        <section class="card gap-3" aria-labelledby="issued-h">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-col">
                    <span class="label">{{ $issued->kind->label() }} issued</span>
                    <h2 id="issued-h" class="m-0 num text-[22px] font-extrabold">{{ $issued->number }}</h2>
                    <span class="text-muted">{{ $issued->isTransferOut() ? ($issued->note ?: 'Transfer out') : $issued->billTo() }} · {{ $issued->issued_on->format('j M Y') }} · {{ fmt_rs($issued->total) }}</span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('invoices.print', $issued) }}" target="_blank" rel="noopener" class="btn btn-primary"><x-icon name="printer" :size="16" /> Print / save as PDF</a>
@unless ($issued->isTransferOut())
                                        <a href="{{ whatsapp_url($issued->customer?->phone ?? $issued->distributor->phone, \App\Support\Company::get()->name." {$issued->kind->label()} {$issued->number}\nTo: {$issued->billTo()}\nDate: {$issued->issued_on->format('j M Y')}\nUnits ".fmt_num(abs($issued->units)).' + bonus '.fmt_num(abs($issued->bonus))."\nTotal: ".fmt_rs($issued->total)) }}" target="_blank" rel="noopener" class="btn">Share on WhatsApp</a>
                    @endunless
                </div>
            </div>
        </section>
    @endif

    @if ($kinds !== [])
        <section id="new-invoice" class="card scroll-mt-4 gap-4" aria-labelledby="new-h">
            <h2 id="new-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c1)"><x-icon name="receipt" /></span><span data-kind-text data-kind-prefix="New ">New {{ mb_strtolower($chosenKind->label()) }}</span></h2>
            <form method="post" action="{{ $isTransfer ? route('invoices.transfer-out') : route('invoices.store') }}" class="flex flex-col gap-4" id="invoice-form">
                @csrf
                <fieldset class="m-0 flex flex-col gap-1.5 border-0 p-0">
                    <legend class="label mb-1">What it is</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($kinds as $k)
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2.5 {{ $chosenKind === $k ? 'border-accent bg-soft' : 'border-field-line' }}">
                                <input type="radio" name="kind" value="{{ $k->value }}" @checked($chosenKind === $k) class="size-4 accent-[var(--sky-accent)]" data-kind-label="{{ mb_strtolower($k->label()) }}" data-action="{{ $k === InvoiceKind::TransferOut ? route('invoices.transfer-out') : route('invoices.store') }}" data-transfer="{{ $k === InvoiceKind::TransferOut ? '1' : '0' }}">
                                <span class="flex flex-col leading-tight"><b>{{ $k->label() }}</b><span class="text-[13px] text-muted">{{ $kindHelp[$k->value] }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[2fr_1.2fr_1fr_1fr]">
                    <div class="flex min-w-0 flex-col gap-1.5" data-account-only @if ($isTransfer) hidden @endif>
                        <label for="inv-account" class="label">Bill to</label>
                        <select id="inv-account" name="account" required class="field" data-search @disabled($isTransfer)>
                            <option value="">Choose a distributor or direct customer…</option>
                            <optgroup label="Distributors">
                                @foreach ($distributorAccounts as $a)
                                    <option value="{{ $a->key() }}" @selected($chosenAccount === $a->key()) data-rep="{{ $lastReps[$a->distributor->id] ?? '' }}">{{ $a->name() }} · {{ $a->sub() }}</option>
                                @endforeach
                            </optgroup>
                            <optgroup label="Direct customers">
                                @foreach ($directAccounts as $a)
                                    <option value="{{ $a->key() }}" @selected($chosenAccount === $a->key()) data-rep="{{ $customerReps[$a->customer->id] ?? '' }}">{{ $a->name() }}{{ $a->customer->area ? ' · '.$a->customer->area : '' }}</option>
                                @endforeach
                            </optgroup>
                        </select>
                        <span class="text-[13px] text-muted">Not in the list? <a href="{{ route('customers.index', ['add' => 'direct']) }}">New direct customer</a>.</span>
                    </div>
                    <div class="flex min-w-0 flex-col gap-1.5" data-account-only @if ($isTransfer) hidden @endif>
                        <label for="inv-rep" class="label">Medical rep</label>
                        <select id="inv-rep" name="medical_rep" required class="field" data-invoice-rep @disabled($isTransfer)>
                            <option value="">Choose a rep…</option>
                            @foreach ($reps as $r)
                                <option value="{{ $r->id }}" @selected((string) $chosenRep === (string) $r->id)>{{ $r->name }}</option>
                            @endforeach
                            <option value="none" @selected($chosenRep === 'none')>No medical rep (no incentive)</option>
                        </select>
                        <span class="text-[13px] text-muted">Their incentive comes from this invoice. A direct customer’s own rep, or the rep on the distributor’s last invoice, is filled in.</span>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="inv-date" class="label">Date</label>
                        <input id="inv-date" name="issued_on" type="date" required max="{{ now()->toDateString() }}" value="{{ old('issued_on', \App\Support\Period::defaultDay($period)) }}" data-working-month="{{ $period->format('Y-m') }}" class="field">
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="inv-ref" class="label">Reference (optional)</label>
                        <input id="inv-ref" name="reference" maxlength="100" value="{{ old('reference') }}" class="field" placeholder="Order or delivery no.">
                    </div>
                </div>

                <div class="flex flex-col gap-2">
                    <span class="label">Products</span>
                    <div class="table-wrap">
                        <table class="data">
                            <thead><tr><th scope="col">Product</th><th scope="col" class="r">Units</th><th scope="col" class="r" data-account-only @if ($isTransfer) hidden @endif>Bonus</th><th scope="col" class="r" data-account-only @if ($isTransfer) hidden @endif title="Price per bonus unit; leave blank to give it free">Bonus price</th><th scope="col"><span class="sr-only">Remove</span></th></tr></thead>
                            <tbody id="invoice-lines">
                                @foreach ($oldLines as $i => $line)
                                    @include('billing::_line-input', ['i' => $i, 'line' => $line, 'noBonus' => $isTransfer])
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <template id="invoice-line-template">@include('billing::_line-input', ['i' => '__i__', 'line' => [], 'noBonus' => $isTransfer])</template>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <button type="button" class="btn btn-sm" data-add-row="#invoice-lines" data-template="#invoice-line-template"><x-icon name="plus" :size="15" /> Add line</button>
                        {{-- Live, before taxes: the exact invoice with taxes is under "Check figures" --}}
                        <p class="m-0 rounded-full bg-sunk px-3.5 py-1.5 text-[13px]" data-invoice-total aria-live="polite" hidden></p>
                    </div>
                    <p class="m-0 text-[13px] text-muted" data-account-only @if ($isTransfer) hidden @endif><b>Bonus:</b> any product can go as bonus. For a bonus item on its own, leave Units at 0 and enter the Bonus quantity. Bonus goes out free (Rs 0) unless you enter a Bonus price per unit. Bonus units always leave stock.</p>
                    <span class="text-[13px] text-muted" data-account-only @if ($isTransfer) hidden @endif>Prices, sales tax and withholding tax come from each product’s rate on the invoice date.</span>
                    <span class="text-[13px] text-muted" data-transfer-only @unless ($isTransfer) hidden @endunless>Valued at each product’s trade price on the date, with no sales tax or withholding tax. No account or ledger is charged.</span>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="inv-note" class="label"><span data-account-only @if ($isTransfer) hidden @endif>Note on the invoice (optional)</span><span data-transfer-only @unless ($isTransfer) hidden @endunless>Comment: why it is transferred out</span></label>
                    <input id="inv-note" name="note" maxlength="255" value="{{ old('note') }}" class="field" @required($isTransfer) data-transfer-required placeholder="{{ $isTransfer ? 'e.g. Expired batch 2410' : '' }}" data-transfer-placeholder="e.g. Expired batch 2410">
                </div>

                @if ($preview)
                    <div class="flex flex-col gap-3 rounded-2xl bg-sunk p-3.5" role="status" aria-live="polite">
                        <b>Check the figures for {{ $preview['to'] }}</b>
                        @include('billing::_lines', ['lines' => $preview['lines'], 'totals' => $preview['totals']])
                        <div class="flex justify-end text-[20px] font-extrabold">Total {{ fmt_rs($preview['totals']['total']) }}</div>
                    </div>
                @endif

                <div class="flex flex-wrap gap-2">
                    <button name="action" value="preview" class="btn">Check figures</button>
                    <button name="action" value="issue" class="btn btn-primary" data-busy-label="Issuing…" data-confirm="Issue it? It gets a number, stock{{ $isTransfer ? '' : ' and the ledger' }} update, and corrections go through a credit note." data-confirm-transfer="Issue it? It gets a number, the stock leaves inventory, and corrections go through a credit note." data-confirm-account="Issue it? It gets a number, stock and the ledger update, and corrections go through a credit note.">Issue <span data-kind-text>{{ mb_strtolower($chosenKind->label()) }}</span></button>
                </div>
            </form>
        </section>
    @endif

    <section id="issued" class="card scroll-mt-4" aria-labelledby="list-h">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="list-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c3)"><x-icon name="receipt" /></span>{{ $period->format('F Y') }}</h2>
            <form method="get" class="flex flex-wrap items-end gap-2" aria-label="Show one account">
                <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                <div class="flex flex-col gap-1">
                    <label for="f-account" class="label">Account</label>
                    <select id="f-account" name="account" class="field min-h-10 w-auto min-w-[240px] py-1.5" data-autosubmit>
                        <option value="">All accounts</option>
                        @foreach ($accounts as $a)
                            <option value="{{ $a->key() }}" @selected($filter?->key() === $a->key())>{{ $a->name() }}{{ $a->isDirectCustomer() ? ' (direct)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button class="btn btn-sm">Show</button></noscript>
            </form>
        </div>
        @if ($month->isNotEmpty())
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th scope="col">Date</th><th scope="col">Number</th><th scope="col">Type</th><th scope="col">Bill to</th><th scope="col" class="r">Total Rs</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach ($month as $inv)
                        <tr>
                            <td class="whitespace-nowrap text-muted tabular-nums">{{ $inv->issued_on?->format('j M') }}</td>
                            <td class="num font-semibold">{{ $inv->number }}</td>
                            <td>{{ $inv->kind->label() }}</td>
                            <td>@if ($inv->isTransferOut())<span class="text-muted">No account</span>@if ($inv->note)<span class="block text-[13px] text-muted">{{ $inv->note }}</span>@endif @else{{ $inv->billTo() }}<span class="block text-[13px] text-muted">{{ $inv->customer && $inv->distributor->is_direct ? 'Direct customer · ' : '' }}{{ $inv->medicalRep ? 'MR '.$inv->medicalRep->name : 'No MR' }}</span>@endif</td>
                            <td class="r">{{ fmt_num($inv->total) }}</td>
                            <td><x-chip :tone="$inv->status === InvoiceStatus::Cancelled ? 'mute' : $inv->kind->tone()">{{ $inv->status->label() }}</x-chip></td>
                            <td class="whitespace-nowrap text-right">
                                <a href="{{ route('invoices.print', $inv) }}" target="_blank" rel="noopener" class="btn btn-sm" aria-label="Print or save {{ $inv->number }} as PDF" data-row-target><x-icon name="printer" :size="15" /> Print</a>
                                @if ($canIssue && $inv->kind === \App\Modules\Billing\Enums\InvoiceKind::Invoice)
                                    <a href="{{ route('invoices.index', ['period' => $period->format('Y-m'), 'duplicate' => $inv->id]) }}#new-invoice" class="btn btn-sm" aria-label="New invoice like {{ $inv->number }}" title="Start a new invoice with the same bill-to, rep and products">Duplicate</a>
                                @endif
                                @if ($canCancel && $inv->status === InvoiceStatus::Issued && ! $inv->isCreditNote())
                                    <span class="action-apart"><a href="#cancel-{{ $inv->id }}" data-drawer="#cancel-{{ $inv->id }}" data-drawer-title="Cancel {{ $inv->number }}" class="btn btn-sm btn-destructive" aria-label="Cancel {{ $inv->number }}">Cancel invoice</a></span>
                                    <section id="cancel-{{ $inv->id }}" class="card text-left" aria-labelledby="cn-h-{{ $inv->id }}" data-drawer-source>
                                        <h2 id="cn-h-{{ $inv->id }}" class="card-title">Cancel {{ $inv->number }} with a credit note</h2>
                                        <p class="m-0 text-muted">A credit note reverses {{ $inv->number }} ({{ fmt_rs($inv->total) }}){{ $inv->isTransferOut() ? '' : ' in the ledger' }} and undoes its stock movement{{ $inv->customer && $inv->distributor?->is_direct ? ' and its sales' : '' }}. The {{ mb_strtolower($inv->kind->label()) }} stays on record, marked cancelled.</p>
                                        <form method="post" action="{{ route('invoices.cancel', $inv) }}" class="grid gap-4">
                                            @csrf
                                            <div class="flex flex-col gap-1.5">
                                                <label for="cn-reason-{{ $inv->id }}" class="label">Reason</label>
                                                <input id="cn-reason-{{ $inv->id }}" name="reason" required maxlength="255" class="field" placeholder="e.g. Wrong quantity">
                                            </div>
                                            <div class="flex gap-2">
                                                <button class="btn btn-danger" data-busy-label="Cancelling…">Cancel {{ mb_strtolower($inv->kind->label()) }}</button>
                                                <button type="button" class="btn" data-drawer-close>Keep it</button>
                                            </div>
                                        </form>
                                    </section>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $month->links() }}
        @else
            <x-empty>No invoices in {{ $period->format('F Y') }}{{ $filter ? ' for '.$filter->name() : '' }} yet.</x-empty>
        @endif
    </section>
</x-layouts.app>
