@php
    use App\Modules\Billing\Enums\InvoiceKind;
    $chosenKind = InvoiceKind::issuableFrom(old('kind', $kind->value));
    $chosenAccount = old('account', $filter?->key() ?? ($accounts->count() === 1 ? $accounts->first()->key() : null));
    $distributorAccounts = $accounts->reject->isDirectCustomer();
    $directAccounts = $accounts->filter->isDirectCustomer();
    $oldLines = old('lines') ?: [[]];
@endphp
<details class="invoice-editor" id="new-invoice" @if ($creating) open @endif>
    <summary class="invoice-summary btn btn-sm"><span>Hide form</span><span>Show form</span></summary>
    <form method="post" action="{{ route('invoices.store') }}" id="invoice-form" data-price-url="{{ route('invoices.preview') }}">
        @csrf
        <section class="card bill-fields">
            <fieldset class="bill-types">
                <legend class="sr-only">Document type</legend>
                @foreach (InvoiceKind::issuable() as $k)
                    <label class="bill-kind">
                        <input type="radio" name="kind" value="{{ $k->value }}" @checked($chosenKind === $k) class="sr-only">
                        <x-icon :name="$k === InvoiceKind::Invoice ? 'receipt' : 'box'" :size="16" />
                        {{ $k === InvoiceKind::Invoice ? 'Invoice' : 'Return' }}
                    </label>
                @endforeach
            </fieldset>

            <div class="bill-customer">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="inv-account" class="label">Bill to</label>
                    <select id="inv-account" name="account" required class="field" data-search>
                        <option value="">Choose a distributor or direct customer…</option>
                        <optgroup label="Distributors">
                            @foreach ($distributorAccounts as $a)
                                <option value="{{ $a->key() }}" @selected($chosenAccount === $a->key())>{{ $a->name() }} · {{ $a->sub() }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="Direct customers">
                            @foreach ($directAccounts as $a)
                                <option value="{{ $a->key() }}" @selected($chosenAccount === $a->key())>{{ $a->name() }}{{ $a->customer->area ? ' · '.$a->customer->area : '' }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                    @if ($canAddDirect)
                        <a class="text-xs font-bold" href="{{ route('customers.index', $q + ['add' => 'direct']) }}#direct-form">Add a direct customer</a>
                    @endif
                </div>
                <x-transaction-date id="inv-date" name="issued_on" label="Invoice date" :period="$period" />
            </div>

            <div class="flex flex-col gap-2">
                <div class="table-wrap">
                    <table class="data invoice-items" aria-label="Products">
                        <thead><tr><th scope="col">Product</th><th scope="col" class="r">Paid units</th><th scope="col" class="r">Free units</th><th scope="col"><span class="sr-only">Remove</span></th></tr></thead>
                        <tbody id="invoice-lines">
                            @foreach ($oldLines as $i => $line)
                                @include('billing::_line-input', ['i' => $i, 'line' => $line])
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <template id="invoice-line-template">@include('billing::_line-input', ['i' => '__i__', 'line' => []])</template>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <button type="button" class="btn btn-sm" data-add-row="#invoice-lines" data-template="#invoice-line-template"><x-icon name="plus" :size="15" /> Add product</button>
                    <span class="text-xs text-muted">For a free item, enter 0 paid units.</span>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <label for="inv-ref" class="label">Order or delivery number <span class="text-muted">(optional)</span></label>
                    <input id="inv-ref" name="reference" maxlength="100" value="{{ old('reference') }}" class="field">
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="inv-note" class="label">Note <span class="text-muted">(optional)</span></label>
                    <input id="inv-note" name="note" maxlength="255" value="{{ old('note') }}" class="field">
                </div>
            </div>
            <details class="fold" data-bill-breakdown @if (! $preview) hidden @endif>
                <summary>Prices and taxes by product</summary>
                <div>@if ($preview) @include('billing::_lines', $preview) @endif</div>
            </details>
        </section>
        <aside class="card bill-total" aria-label="Invoice totals">
            <h2 class="card-title">Bill summary</h2>
            <div data-bill-result aria-live="polite" aria-atomic="true">
                @if ($preview)
                    @include('billing::_summary', ['preview' => $preview])
                @else
                    <p class="text-sm text-muted">Choose an account, a product and the quantity to see the total.</p>
                @endif
            </div>
            <button type="submit" name="action" value="preview" class="btn btn-primary" data-preview-action>Check figures</button>
            <small class="text-muted">Prices and taxes use the invoice date. Nothing is saved until you issue the bill.</small>
        </aside>
    </form>
</details>
