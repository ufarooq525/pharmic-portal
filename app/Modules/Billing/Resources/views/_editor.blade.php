@php
    use App\Modules\Billing\Enums\InvoiceKind;
    $dummy = $dummy ?? false;
    $batches = $batches ?? [];
@endphp
<details class="invoice-editor" id="new-invoice" @if ($creating) open @endif>
    <summary class="invoice-summary btn btn-sm" @if ($correcting || $dummy) hidden @endif><span>Hide form</span><span>Show form</span></summary>
    <form method="post" action="{{ $dummy ? route('invoices.dummy.store') : ($isTransfer ? route('invoices.transfer-out') : route('invoices.store')) }}" data-transfer-url="{{ route('invoices.transfer-out.preview') }}" id="invoice-form" data-price-url="{{ route($dummy ? 'invoices.dummy.preview' : 'invoices.preview') }}" data-batches="{{ json_encode((object) $batches) }}">
        @csrf
        <section class="card bill-fields">
            @if ($correcting)
                <input type="hidden" name="corrects" value="{{ $correcting->id }}">
                <div class="rounded-xl bg-sunk p-4 grid gap-2">
                    <b>Correct {{ $correcting->number }} · {{ fmt_rs($correcting->total, 2) }}</b>
                    <span>The original will be reversed with a credit note. Existing payments stay on this account. Check the dated rates and reps before replacing it.</span>
                    <label class="label" for="correction-reason">Reason for correction</label>
                    <input name="correction_reason" id="correction-reason" value="{{ old('correction_reason') }}" required maxlength="255" class="field">
                </div>
            @endif
            @if ($dummy)
                <input type="hidden" name="kind" value="dummy">
                <div class="grid gap-1 rounded-xl border border-line bg-sunk p-4">
                    <b>Dummy invoice</b>
                    <span class="text-sm">For reference only. Saving won’t move stock or charge this account.</span>
                </div>
            @else
            <fieldset class="bill-types" @if ($correcting) hidden @endif>
                <legend class="sr-only">Document type</legend>
                @foreach ($kinds as $k)
                    <label class="bill-kind" title="{{ $kindHelp[$k->value] }}">
                        <input type="radio" name="kind" value="{{ $k->value }}" @checked($chosenKind === $k) class="sr-only" data-kind-label="{{ mb_strtolower($k->label()) }}" data-action="{{ $k === InvoiceKind::TransferOut ? route('invoices.transfer-out') : route('invoices.store') }}" data-transfer="{{ $k === InvoiceKind::TransferOut ? '1' : '0' }}">
                        <x-icon :name="$k === InvoiceKind::Invoice ? 'receipt' : 'box'" :size="16" />
                        {{ $k === InvoiceKind::ReturnInvoice ? 'Return' : $k->label() }}
                    </label>
                @endforeach
            </fieldset>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="flex min-w-0 flex-col gap-1.5" data-account-only @if ($isTransfer) hidden @endif>
                    <label id="bill-to-label" for="inv-account" class="label">Bill to</label>
                    @if ($correcting)
                        <input type="hidden" name="account" value="{{ $correcting->account() }}">
                        <input id="inv-account" class="field" readonly value="{{ $correcting->billTo() }}">
                    @else
                    <select id="inv-account" name="account" required class="field" data-search @disabled($isTransfer)>
                        <option value="">Choose a distributor or direct customer…</option>
                        <optgroup label="Distributors">
                            @foreach ($distributorAccounts as $a)
                                <option value="{{ $a->key() }}" @selected($chosenAccount === $a->key()) data-rep="{{ $lastReps[$a->distributor->id] ?? '' }}" @isset($accountBalances[$a->key()]) data-balance="{{ $accountBalances[$a->key()] }}" @endisset>{{ $a->name() }} · {{ $a->sub() }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="Direct customers">
                            @foreach ($directAccounts as $a)
                                <option value="{{ $a->key() }}" @selected($chosenAccount === $a->key()) data-rep="{{ $customerReps[$a->customer->id] ?? '' }}" @isset($accountBalances[$a->key()]) data-balance="{{ $accountBalances[$a->key()] }}" @endisset>{{ $a->name() }}{{ $a->customer->area ? ' · '.$a->customer->area : '' }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                    @endif
                    @if (($accountBalances ?? null) !== null)
                        @php
                            $shown = $accountBalances[$correcting ? $correcting->account() : $chosenAccount] ?? null;
                        @endphp
                        <p class="m-0 text-[13px] font-bold @if ($shown > 0) text-warn @else text-muted @endif" data-account-balance aria-live="polite" @if ($shown === null) hidden @endif>@if ($shown !== null){{ $shown > 0 ? 'Outstanding today: '.fmt_rs($shown, 2) : ($shown < 0 ? 'Paid in advance: '.fmt_rs(-$shown, 2) : 'Nothing outstanding today') }}@endif</p>
                    @endif
                    @if ($canAddDirect && ! $correcting)<a class="text-xs font-bold" href="{{ route('customers.direct.index', $q + ['add' => 'direct']) }}#direct-form">New direct customer</a>@endif
                </div>
                @unless ($dummy)
                <div class="flex min-w-0 flex-col gap-1.5" data-account-only data-rep-field @if ($packsFrom = \App\Modules\Payroll\Support\IncentiveBasis::packsFrom()) data-packs-from="{{ $packsFrom->toDateString() }}" @endif @if ($isTransfer) hidden @endif>
                    <label for="inv-rep" class="label">Medical rep</label>
                    <select id="inv-rep" name="medical_rep" required class="field" data-invoice-rep @disabled($isTransfer)>
                        <option value="">Choose a rep…</option>
                        @foreach ($reps as $r)
                            <option value="{{ $r->id }}" @selected((string) $chosenRep === (string) $r->id)>{{ $r->name }}</option>
                        @endforeach
                        <option value="auto" @selected($chosenRep === 'auto')>Direct only · Use product reps and customer default</option>
                        <option value="none" @selected($chosenRep === 'none')>No medical rep (no incentive)</option>
                    </select>
                    <span class="text-[13px] text-muted">Product reps take priority on direct sales. Choose No medical rep to leave every line unassigned.</span>
                </div>
                @if ($packsFrom)
                    <p class="m-0 self-end text-[13px] text-muted" data-rep-note hidden>No medical rep on invoices to distributors from {{ $packsFrom->format('F Y') }}. Reps earn on these packs through the distributor’s customer-wise file.</p>
                @endif
                @endunless
                <div class="flex flex-col gap-1.5">
                    <label for="inv-date" class="label">Date</label>
                    @if ($correcting)
                        <input name="issued_on" type="hidden" value="{{ $correcting->issued_on->toDateString() }}">
                        <input id="inv-date" class="field" readonly value="{{ $correcting->issued_on->format('d-m-Y') }}">
                    @else
                    <input id="inv-date" name="issued_on" type="date" required @unless ($period->isFuture()) max="{{ now()->toDateString() }}" @endunless value="{{ old('issued_on', now()->isSameMonth($period) ? today()->toDateString() : $period->endOfMonth()->toDateString()) }}" data-working-month="{{ $period->format('Y-m') }}" class="field">
                    @endif
                    @if ($period->isFuture())
                        <p class="text-sm text-warn">Future dates cannot be issued. Choose today or an earlier date.</p>
                    @endif
                </div>
                <div class="flex flex-col gap-3 sm:flex-row {{ $dummy ? 'sm:col-span-2' : '' }}">
                    <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                        <label for="inv-ref" class="label">Reference (optional)</label>
                        <input id="inv-ref" name="reference" maxlength="100" value="{{ old('reference', $correcting?->reference) }}" class="field" placeholder="Order or delivery no.">
                    </div>
                </div>
            </div>

            <div class="flex flex-col gap-2">
                <span class="label">Products</span>
                @if ($dummy)<p class="text-sm text-muted">Leave TP blank to use the dated trade price. An entered price applies only to this document.</p>@endif
                <div class="table-wrap">
                    <table class="data invoice-items" aria-label="Products">
                        <thead><tr><th scope="col">Product</th><th scope="col" class="r">Units</th><th scope="col" class="r" data-account-only @if ($isTransfer) hidden @endif>Bonus</th><th scope="col" class="r" data-account-only @if ($isTransfer) hidden @endif title="Price per bonus unit; leave blank to give it free">Bonus price</th><th scope="col" class="r" data-account-only @if ($isTransfer) hidden @endif title="TP discount on this line; leave blank to use the % for all lines">Discount %</th><th scope="col"><span class="sr-only">Remove</span></th></tr></thead>
                        <tbody id="invoice-lines">
                            @foreach ($oldLines as $i => $line)
                                @include('billing::_line-input', ['i' => $i, 'line' => $line, 'noBonus' => $isTransfer])
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <template id="invoice-line-template">@include('billing::_line-input', ['i' => '__i__', 'line' => [], 'noBonus' => $isTransfer])</template>
                {{-- Batches in stock, earliest expiry first: an invoice line fills the first, and its batch field suggests them all. --}}
                @foreach ($batches as $productId => $list)
                    <datalist id="batches-{{ $productId }}">
                        @foreach ($list as $b)
                            <option value="{{ $b['batch'] }}">{{ $b['expiry'] ? 'Expiry '.\Carbon\CarbonImmutable::parse($b['expiry'])->format('d-m-Y').' · ' : '' }}{{ fmt_num($b['units']) }} in stock</option>
                        @endforeach
                    </datalist>
                @endforeach
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <button type="button" class="btn btn-sm" data-add-row="#invoice-lines" data-template="#invoice-line-template"><x-icon name="plus" :size="15" /> Add product</button>
                    </div>
                <p class="m-0 text-[13px] text-muted" data-account-only @if ($isTransfer) hidden @endif>Leave Bonus price blank for free items. For bonus only, leave Units blank.</p>
                <span class="text-[13px] text-muted" data-account-only @if ($isTransfer || $dummy) hidden @endif>Prices, sales tax and withholding tax come from each product’s rate on the invoice date.</span>
                <span class="text-[13px] text-muted" data-transfer-only @unless ($isTransfer) hidden @endunless>Valued at each product’s trade price on the date, with no sales tax or withholding tax. No account or ledger is charged.</span>
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="inv-note" class="label"><span data-account-only @if ($isTransfer) hidden @endif>Note on the invoice (optional)</span><span data-transfer-only @unless ($isTransfer) hidden @endunless>Comment: why it is transferred out</span></label>
                <input id="inv-note" name="note" maxlength="255" value="{{ old('note', $correcting?->note) }}" class="field" @required($isTransfer) data-transfer-required placeholder="{{ $isTransfer ? 'e.g. Expired batch 2410' : '' }}" data-transfer-placeholder="e.g. Expired batch 2410">
            </div>

            @unless ($dummy)
            @if (filled($terms = \App\Support\Company::get()->warrantyText))
                <div data-warranty @if ($chosenKind !== InvoiceKind::Invoice) hidden @endif>
                    <label class="flex items-center gap-2 font-semibold">
                        <input type="checkbox" name="warranty" value="1" class="size-4" @checked(old('kind') ? old('warranty') : ! empty($correcting?->print_snapshot['warranty'])) @disabled($chosenKind !== InvoiceKind::Invoice)>
                        Print warranty
                    </label>
                    <details><summary class="link-btn">Read warranty</summary><p class="whitespace-pre-line text-sm">{{ $terms }}</p></details>
                </div>
            @else
                <div data-warranty @if ($chosenKind !== InvoiceKind::Invoice) hidden @endif>
                    <label class="flex items-center gap-2 font-semibold">
                        <input type="checkbox" class="size-4" disabled aria-describedby="warranty-help"> Print warranty
                    </label>
                    <p class="mt-1 text-sm text-muted" id="warranty-help">
                        @can('users.manage')
                            <a class="link-btn" href="{{ route('company.edit') }}#warranty-text" target="_blank" rel="noopener">Set up invoice warranty</a>
                            in Company settings before starting your next invoice.
                        @else
                            Ask an administrator to add warranty text in Company settings.
                        @endcan
                    </p>
                </div>
            @endif
            @endunless
            <details class="fold" data-bill-breakdown @if (! $preview) hidden @endif>
                <summary>{{ $dummy ? 'Prices and taxes by product' : 'Prices, reps and taxes by product' }}</summary>
                <div>@if ($preview) @include('billing::_lines', ['precision' => 2] + $preview) @endif</div>
            </details>
        </section>
        <aside class="card bill-total" aria-label="Invoice totals">
            <h2 class="card-title">Bill summary</h2>
            <div class="flex min-w-0 flex-1 flex-col gap-1.5" data-account-only @if ($isTransfer) hidden @endif>
                <label for="inv-discount" class="label">TP discount, all lines (%)</label>
                <input id="inv-discount" name="discount_percent" type="number" min="0" max="100" step="0.01" inputmode="decimal" aria-describedby="discount-help" value="{{ old('discount_percent', $duplicate?->discount_percent) }}" placeholder="0" class="field" @disabled($isTransfer)>
                <small id="discount-help" class="text-muted">Applies to billed units at trade price before tax, on every line without its own %. Bonus stays unchanged.</small>
            </div>
            <div data-bill-result aria-live="polite" aria-atomic="true">
                @if ($preview)
                    @include('billing::_summary', ['preview' => $preview])
                @else
                    <p class="text-sm text-muted">Choose an account, a product and the quantity to see the total.</p>
                @endif
            </div>
            <button type="submit" name="action" value="preview" class="btn btn-primary" data-preview-action>Check figures</button>
            <small class="text-muted">{{ $dummy ? 'Blank prices use the rate on the selected date.' : 'Rates use the selected date. Nothing is saved until you confirm.' }}</small>
        </aside>
        <div class="phone-issue">
            <span>Total <strong data-phone-total>—</strong></span>
            <button type="button" class="btn btn-primary" data-phone-issue disabled>{{ $dummy ? 'Save dummy' : 'Issue' }}</button>
        </div>
    </form>
</details>
