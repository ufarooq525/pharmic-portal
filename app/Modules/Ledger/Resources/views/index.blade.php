@php
    use App\Modules\Ledger\Models\Payment;
    $s = $statement;
    $closingLabel = $s && $s['closing'] < 0 ? 'Paid in advance' : 'Balance due';
    $closingNote = $range->to->greaterThanOrEqualTo(now()->startOfDay()) ? 'Today' : $range->to->format('j M Y');
    $openingNote = $range->from->format('j M Y');
    // The Period choice travels with every link: custom keeps its dates, the others just their name.
    $choiceQuery = $preset === 'custom' ? $range->query() : ($preset === 'month' ? [] : ['range' => $preset]);
    $rangeQuery = fn (array $extra = []) => array_merge(['account' => $current?->key(), 'period' => $period->format('Y-m')], $choiceQuery, $extra);
    $owing = $accounts->filter(fn ($a) => ($balances[$a->key()] ?? 0) > 0);
    // The statement pages through the year; a later page starts from the balance brought forward.
    $entries = $s ? \App\Support\Paginate::collection($s['rows'], 50, 'entries_page', 'statement') : null;
    $broughtForward = $entries && $entries->currentPage() > 1 ? $s['rows'][$entries->firstItem() - 2]['balance'] : null;
    $monthName = $period->format('F');
    // A balance the way ledgers write it: the amount, then Dr (they owe us) or Cr (we owe them / advance).
    $drcr = fn (float $v) => fmt_num(abs($v)).' '.($v < 0 ? 'Cr' : 'Dr');
    $tones = ['mute' => 'bg-sunk text-ink', 'warn' => 'bg-warn-soft text-warn', 'ok' => 'bg-ok-soft text-ok', 'info' => 'bg-soft text-softfg'];
@endphp
<x-layouts.app title="Ledger & payments" description="Each distributor's and direct customer's account: invoices, return invoices, credit notes and payments.">
    <x-page-header title="Ledger & payments" sub="What each distributor and direct customer owes today: invoices (including both taxes) less return invoices, credit notes and payments. Check a distributor’s statement against theirs at month end." />

    <div class="ledger-layout flex flex-wrap items-start gap-5">
        <nav aria-label="Accounts" class="no-print flex w-full max-w-[340px] flex-[1_1_300px] flex-col gap-1 rounded-[20px] bg-surface p-2.5 shadow-[var(--sky-shadow)]">
            {{-- One line for the whole book, then a live search over the accounts --}}
            <p class="m-0 px-3 pt-1.5 pb-1 text-[13px]"><b>{{ $owing->count() }} of {{ $accounts->count() }}</b> accounts owe <b class="num">Rs {{ fmt_num($owing->sum(fn ($a) => $balances[$a->key()])) }}</b> today</p>
            <div class="px-1 pb-1.5">
                <label for="acc-find" class="sr-only">Find a distributor or customer</label>
                <input id="acc-find" type="search" class="field min-h-10 py-1.5" placeholder="Find a distributor or customer…" autocomplete="off" data-filter-list="#acc-list">
            </div>
            @if ($accounts->isEmpty())
                <x-empty>No accounts yet.</x-empty>
                @can('customers.view')<a class="btn" href="{{ route('customers.index') }}">Open customers</a>@endcan
            @endif
            <div id="acc-list" class="flex flex-col gap-1">
            @foreach ($accounts as $d)
                @php($due = $balances[$d->key()] ?? 0)
                @php($isCurrent = $current?->key() === $d->key())
                <div class="ledger-account" data-filter-item>
                    <a href="{{ route('ledger.index', $rangeQuery(['account' => $d->key()])) }}" @if ($isCurrent) aria-current="page" @endif
                       class="flex min-h-14 items-center justify-between gap-2.5 rounded-[14px] border-2 px-3 py-2.5 text-ink no-underline {{ $isCurrent ? 'border-accent bg-soft' : 'border-transparent hover:bg-sunk' }}">
                        <span class="flex min-w-0 flex-col"><b class="font-bold">{{ $d->name() }}</b><span class="text-[13px] text-muted">{{ $d->sub() }}{{ isset($lastPaid[$d->key()]) ? ' · paid '.\Carbon\Carbon::parse($lastPaid[$d->key()])->format('j M') : '' }}</span></span>
                        {{-- Neutral: owing is normal, not an alarm. Only an advance (we owe them) gets a colour. --}}
                        <x-chip :tone="$due < 0 ? 'info' : 'mute'" class="num">{{ fmt_rs(abs($due)) }}{{ $due < 0 ? ' paid in advance' : '' }}</x-chip>
                    </a>
                    @if ($canRecord)
                        <a href="{{ route('ledger.index', $rangeQuery(['account' => $d->key()])) }}#pay-form" data-drawer="#pay-form" class="record-link" aria-label="Record payment for {{ $d->name() }}">Record payment</a>
                    @endif
                </div>
            @endforeach
            </div>
            <p class="m-0 px-3 py-2 text-[13px] text-muted" data-filter-empty hidden>No account matches.</p>
            @php($unpaid = $accounts->reject(fn ($a) => isset($lastPaid[$a->key()]))->count())
            <p class="m-0 px-3 py-2 text-[13px] text-muted">Balance due today, Rs. Highest first.{{ $unpaid ? ' '.$unpaid.' of '.$accounts->count().' have no payment yet.' : '' }}</p>
        </nav>

        @if ($current && $s)
            <div class="statement-panel flex min-w-0 flex-[999_1_560px] flex-col gap-4">
                {{-- Printed statements carry a proper heading --}}
                <div class="hidden print:block">
                    <p class="m-0 text-[18px] font-extrabold">{{ \App\Support\Company::get()->name }}</p>
                    <p class="m-0 text-[14px] font-bold">Statement of account: {{ $current->name() }}, {{ $current->sub() }}</p>
                    <p class="m-0 text-[13px]">{{ $range->from->format('d-m-Y') }} to {{ $range->to->format('d-m-Y') }} · printed {{ now()->format('d-m-Y H:i') }} · Dr = owed to {{ \App\Support\Company::get()->name }}</p>
                </div>
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 class="m-0 text-[22px] font-extrabold tracking-[-0.015em] print:hidden">{{ $current->name() }} · {{ $range->label() }}</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="#acc-list" class="btn btn-sm sm:hidden">Accounts</a>
                        <x-print-export :export="route('ledger.export', $rangeQuery())" export-label="Statement (Excel)" print-label="Print statement">
                            <a href="{{ route('ledger.balances.export', ['period' => $period->format('Y-m')]) }}" class="menu-item" role="menuitem"><x-icon name="download" :size="15" /> All balances, {{ $period->format('F Y') }} (Excel)</a>
                        </x-print-export>
                        @can('invoices.issue')
                            <a href="{{ route('invoices.index', ['period' => $period->format('Y-m'), 'account' => $current->key(), 'new' => 1]) }}#new-invoice" class="btn btn-sm"><x-icon name="receipt" :size="15" /> New invoice</a>
                        @endcan
                        @if ($canRecord)<a href="#pay-form" data-drawer="#pay-form" class="btn btn-primary btn-sm"><x-icon name="plus" :size="15" /> Record payment or claim</a>@endif
                    </div>
                </div>

                {{-- One way to pick the dates: a Period choice, applied at once; Custom adds From and To (down to one day) --}}
                <form method="get" action="{{ route('ledger.index') }}" class="no-print flex flex-wrap items-end gap-2" aria-label="Statement period" data-period-form>
                    <input type="hidden" name="account" value="{{ $current->key() }}">
                    <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                    <div class="flex flex-col gap-1">
                        <label for="st-range" class="label">Period</label>
                        <select id="st-range" name="range" class="field min-h-9 w-auto py-1" data-period-choice>
                            @foreach ($presets as $key => $label)
                                <option value="{{ $key }}" @selected($preset === $key)>{{ $label }}{{ $key === 'month' ? ' ('.$period->format('M Y').')' : ($key === 'last' ? ' ('.$period->subMonth()->format('M Y').')' : ($key === 'year' ? ' ('.$period->format('Y').')' : '')) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-end gap-2" data-period-custom @unless ($preset === 'custom') hidden @endunless>
                        <div class="flex flex-col gap-1">
                            <label for="st-from" class="label">From</label>
                            <input id="st-from" type="date" name="from" value="{{ $range->from->toDateString() }}" class="field min-h-9 w-auto py-1" @unless ($preset === 'custom') disabled @endunless>
                        </div>
                        <div class="flex flex-col gap-1">
                            <label for="st-to" class="label">To</label>
                            <input id="st-to" type="date" name="to" value="{{ $range->to->toDateString() }}" class="field min-h-9 w-auto py-1" @unless ($preset === 'custom') disabled @endunless>
                        </div>
                    </div>
                    <noscript><button class="btn btn-sm">Show</button></noscript>
                </form>

                <div class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-2.5">
                    <x-kpi label="Opening balance" :value="$drcr($s['opening'])" :note="$openingNote" />
                    <x-kpi label="Sales (debit)" :value="fmt_rs($s['debit'])" note="incl. sales tax and WHT" />
                    <x-kpi label="Received (credit)" :value="fmt_rs($s['credit'])" :note="'paid '.fmt_num($s['paid']).' · claims '.fmt_num($s['claims']).' · returns '.fmt_num($s['returns'])" />
                    <x-kpi :label="$closingLabel" :value="fmt_rs(abs($s['closing']))" :note="$closingNote" />
                </div>

                <section class="card stmt-compact" aria-labelledby="stmt-h" data-stmt>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="stmt-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c1)"><x-icon name="book" /></span>Statement</h2>
                        <label class="no-print flex items-center gap-2 text-[13px] font-bold"><input type="checkbox" class="size-4 accent-[var(--sky-accent)]" data-stmt-details> Show details</label>
                    </div>
                    <div class="table-wrap">
                        <table class="data stmt-table">
                            <thead>
                            <tr>
                                <th scope="col">Date</th><th scope="col">Type</th><th scope="col">Narration</th><th scope="col" class="r">Debit (Rs)</th><th scope="col" class="r">Credit (Rs)</th><th scope="col" class="r">Balance (Rs)</th>
                                @if ($canRemove)<th scope="col" class="no-print"><span class="sr-only">Actions</span></th>@endif
                            </tr>
                            </thead>
                            <tbody>
                            <tr>
                                <td class="whitespace-nowrap tabular-nums">{{ $broughtForward === null ? $range->from->format('d-m-Y') : '' }}</td>
                                <td></td>
                                <td class="stmt-narration font-semibold">{{ $broughtForward === null ? 'Opening balance' : 'Brought forward from page '.($entries->currentPage() - 1) }}</td>
                                <td class="r" data-label="Debit"></td><td class="r" data-label="Credit"></td>
                                <td class="r whitespace-nowrap font-bold" data-label="Balance">{{ $drcr($broughtForward ?? $s['opening']) }}</td>
                                @if ($canRemove)<td class="no-print"></td>@endif
                            </tr>
                            @foreach ($entries as $r)
                                <tr>
                                    <td class="whitespace-nowrap tabular-nums">{{ $r['date']->format('d-m-Y') }}</td>
                                    <td><span class="inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-[13px] font-bold {{ $tones[$r['tone']] ?? $tones['mute'] }}">{{ $r['type'] }}</span></td>
                                    <td class="stmt-narration min-w-[260px]">
                                        @if ($r['kind'] === 'invoice')
                                            <a href="{{ route('invoices.print', $r['invoice_id']) }}" target="_blank" rel="noopener" class="font-semibold">{{ $r['number'] }}</a>
                                        @else
                                            <span class="font-semibold">{{ $r['number'] }}</span>
                                        @endif
                                        @if ($r['detail'])
                                            {{-- Compact: the first part (units, or the payment's method); the rest under "Show details". Print shows all. --}}
                                            @php([$head, $rest] = array_pad(explode(' · ', $r['detail'], 2), 2, null))
                                            <span class="block text-[13px] text-muted">{{ $head }}@if ($rest)<span class="stmt-detail"> · {{ $rest }}</span>@endif</span>
                                        @endif
                                    </td>
                                    <td class="r" data-label="Debit">{{ $r['debit'] ? fmt_num($r['debit']) : '' }}</td>
                                    <td class="r text-ok" data-label="Credit">{{ $r['credit'] ? fmt_num($r['credit']) : '' }}</td>
                                    <td class="r whitespace-nowrap font-bold" data-label="Balance">{{ $drcr($r['balance']) }}</td>
                                    @if ($canRemove)
                                        <td class="no-print text-right">
                                            @if ($r['kind'] === 'payment')
                                                <form method="post" action="{{ route('ledger.payments.destroy', $r['payment_id']) }}" data-ajax data-confirm="Remove this {{ strtolower($r['type']) }} of {{ fmt_rs($r['credit']) }} from the ledger?">
                                                    @csrf
                                                    @method('delete')
                                                    <button class="btn btn-sm btn-destructive">Remove</button>
                                                </form>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                            </tbody>
                            @if ($entries->isNotEmpty())
                            <tfoot>
                            <tr>
                                <td></td><td></td><td class="stmt-narration">Total · {{ $closingLabel }}</td>
                                <td class="r" data-label="Debit">{{ fmt_num($s['debit']) }}</td><td class="r" data-label="Credit">{{ fmt_num($s['credit']) }}</td><td class="r whitespace-nowrap" data-label="Balance">{{ $drcr($s['closing']) }}</td>
                                @if ($canRemove)<td class="no-print"></td>@endif
                            </tr>
                            </tfoot>
                            @endif
                        </table>
                    </div>
                    {{ $entries->links() }}
                    @if (! $s['rows'])
                        <x-empty>No invoices or payments for {{ $current->name() }} {{ $range->isYear() ? 'in' : 'on' }} {{ $range->label() }}.</x-empty>
                        @if ($canRecord)
                            <a class="btn btn-sm self-start" href="#pay-form" data-drawer="#pay-form">Record payment</a>
                        @endif
                    @endif
                </section>

                @if ($canRecord)
                    <section id="pay-form" class="card" aria-labelledby="pay-h" data-drawer-source data-drawer-size="narrow">
                        <h2 id="pay-h" class="card-title">Record payment or claim · {{ $current->name() }}</h2>
                        <form method="post" action="{{ route('ledger.payments.store') }}" class="grid gap-4 sm:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
                            @csrf
                            <input type="hidden" name="account" value="{{ $current->key() }}">
                            @php($due = $balances[$current->key()] ?? 0)
                            <p class="m-0 rounded-[12px] bg-sunk px-3.5 py-2.5 text-[13px] sm:col-span-full" data-balance="{{ $due }}">
                                <b class="num">{{ fmt_rs(abs($due)) }}</b> {{ $due < 0 ? 'paid in advance' : 'due today' }}
                                <span class="block text-muted" data-after aria-live="polite"></span>
                            </p>
                            <div class="flex flex-col gap-1.5">
                                <label for="p-amount" class="label">Amount, Rs</label>
                                <input id="p-amount" name="amount" type="number" required min="1" step="0.01" inputmode="decimal" value="{{ old('amount') }}" class="field num" data-reduces-balance>
                            </div>
                            <div class="flex flex-col gap-1.5">
                                <label for="p-type" class="label">What it is</label>
                                <select id="p-type" name="type" class="field">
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
                                <label for="p-method" class="label">How it was paid</label>
                                <select id="p-method" name="method" class="field">
                                    <option value="">Not a payment (claim)</option>
                                    @foreach (\App\Modules\Ledger\Enums\PaymentMethod::options() as $key => $label)
                                        <option value="{{ $key }}" @selected(old('method', 'bank') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex flex-col gap-1.5">
                                <label for="p-ref" class="label">Cheque / transaction no.</label>
                                <input id="p-ref" name="reference" maxlength="100" value="{{ old('reference') }}" class="field">
                            </div>
                            <div class="flex flex-col gap-1.5 sm:col-span-full">
                                <label for="p-note" class="label">Narration</label>
                                <input id="p-note" name="note" maxlength="255" value="{{ old('note') }}" class="field" placeholder="e.g. Payment against Nov-26 sale · Discount claim for Oct-26">
                            </div>
                            <div class="sm:col-span-full"><button class="btn btn-primary">Record</button></div>
                        </form>
                    </section>
                @endif

            </div>
        @endif
    </div>
</x-layouts.app>
