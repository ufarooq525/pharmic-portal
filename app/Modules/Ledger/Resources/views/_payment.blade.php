<section id="pay-form" class="card" aria-labelledby="pay-h" data-drawer-source data-drawer-size="narrow">
    <h2 id="pay-h" class="card-title">Record payment or claim · {{ $current->name() }}</h2>
    <form method="post" action="{{ route('ledger.payments.store') }}" class="receipt-fields grid gap-4 sm:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
        @csrf
        <input type="hidden" name="account" value="{{ $current->key() }}">
        <p class="m-0 rounded-[12px] bg-sunk px-3.5 py-2.5 text-[13px] sm:col-span-full" data-balance="{{ $due }}">
            <b class="num">{{ fmt_rs(abs($due), 2) }}</b> {{ $due < 0 ? 'paid in advance' : 'due today' }}
            <span class="block text-muted" data-after aria-live="polite"></span>
        </p>
        <div class="flex flex-col gap-1.5">
            <label for="p-amount" class="label">Amount (Rs)</label>
            <input id="p-amount" name="amount" type="number" required min="0.01" step="0.01" inputmode="decimal" placeholder="0.00" aria-describedby="amount-hint" value="{{ old('amount') }}" class="field num" data-reduces-balance>
            <small id="amount-hint" class="text-muted">Use up to two decimal places, e.g. 1250.50.</small>
        </div>
        <div class="flex flex-col gap-1.5">
            <label for="p-type" class="label">Payment or claim</label>
            <select id="p-type" data-payment-type data-native name="type" class="field">
                @foreach (\App\Modules\Ledger\Enums\PaymentType::options() as $key => $label)
                    <option value="{{ $key }}" @selected(old('type', 'payment') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-col gap-1.5">
            <label for="p-date" class="label">Date</label>
            <input id="p-date" name="paid_on" type="date" required max="{{ now()->toDateString() }}" value="{{ old('paid_on', \App\Support\Period::defaultDay($period)) }}" data-working-month="{{ $period->format('Y-m') }}" class="field">
        </div>
        <div class="flex flex-col gap-1.5">
            <label for="p-method" class="label">Payment method</label>
            <select id="p-method" data-payment-method data-native name="method" class="field">
                <option value="">Not a payment (claim)</option>
                @foreach (\App\Modules\Ledger\Enums\PaymentMethod::options() as $key => $label)
                    <option value="{{ $key }}" @selected(old('method', 'bank') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-col gap-1.5">
            <label for="p-collector" class="label">Collected by</label>
            <select id="p-collector" name="collected_by" class="field">
                <option value="">Unknown</option>
                @foreach ($collectors as $collector)
                    <option value="{{ $collector->id }}" @selected((string) old('collected_by') === (string) $collector->id)>{{ $collector->name }}{{ $collector->id === auth()->id() ? ' (you)' : '' }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-col gap-1.5">
            <label for="p-ref" class="label">Cheque / transaction no.</label>
            <input id="p-ref" name="reference" maxlength="100" value="{{ old('reference') }}" class="field">
        </div>
        <div class="flex flex-col gap-1.5 sm:col-span-full">
            <label for="p-note" class="label">Narration</label>
            <input id="p-note" name="note" maxlength="255" value="{{ old('note') }}" class="field" placeholder="e.g. November invoice settlement">
        </div>
        @include('ledger::_allocation', ['existing'=>false])
        <div class="sm:col-span-full"><button class="btn btn-primary" data-record-receipt>Record payment</button></div>
    </form>
</section>
