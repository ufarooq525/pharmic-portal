<fieldset data-matching class="min-w-0 rounded-xl border border-line p-3 sm:col-span-full">
    <legend class="label px-1">Apply payment</legend>
    <select name="allocation" data-native class="field" aria-label="Apply payment">
        <option value="oldest">Oldest unpaid invoices first</option>
        <option value="manual">Choose invoices</option>
        @unless ($existing)<option value="account">Keep on account</option>@endunless
    </select>
    <div data-match-preview hidden class="mt-3 grid grid-cols-2 gap-2 rounded-xl bg-sunk p-3 text-[13px]" role="status" aria-atomic="true">
        <div><span data-invoice-count></span><strong data-applied class="block tabular-nums wrap-anywhere"></strong></div>
        <div>Left on account<strong data-remaining class="block tabular-nums wrap-anywhere"></strong></div>
    </div>
    <p data-match-info class="mb-0 mt-2 text-[13px] text-muted" aria-live="polite">Any extra stays on the account.</p>
    <div data-manual hidden class="mt-2 max-h-64 overflow-y-auto">
        @foreach ($open as $id => $bill)
            <label data-billed="{{ $bill['date'] }}" class="grid grid-cols-2 items-center gap-2 border-b border-line py-2">
                <span class="text-[13px]"><b>{{ $bill['number'] }}</b>
                    <span class="block">{{ \Carbon\CarbonImmutable::parse($bill['date'])->format('d-m-Y') }}</span>
                    <span class="block">{{ fmt_rs($bill['due']/100,2) }} due</span>
                </span>
                <input class="field num min-w-0" disabled type="number" name="matches[{{ $id }}]" step="0.01" min="0" inputmode="decimal" max="{{ $bill['due']/100 }}" placeholder="Rs 0.00">
            </label>
        @endforeach
    </div>
    @if ($current->isDirectCustomer())
        <p class="mb-0 mt-2 text-[13px] text-muted">Only payments matched to a rep’s invoices reduce that rep’s amount due.</p>
    @endif
</fieldset>
