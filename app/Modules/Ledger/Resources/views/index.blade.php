@php
    use App\Modules\Ledger\Models\Payment;
    $s = $statement;
    $owed = fn (float $v) => $v > 0 ? 'warn' : ($v < 0 ? 'info' : 'ok');
    $closingLabel = $s && $s['closing'] < 0 ? 'Paid in advance' : 'Balance due';
    $closingNote = $range->to->greaterThanOrEqualTo(now()->startOfDay()) ? 'Today' : $range->to->format('j M Y');
    $openingNote = $range->from->format('j M Y');
    $rangeQuery = fn (array $extra = []) => array_merge(['account' => $current?->key(), 'period' => $period->format('Y-m')], $range->query(), $extra);
    $m = collect($month);
    // The statement pages through the year; a later page starts from the balance brought forward.
    $entries = $s ? \App\Support\Paginate::collection($s['rows'], 50, 'entries_page', 'statement') : null;
    $broughtForward = $entries && $entries->currentPage() > 1 ? $s['rows'][$entries->firstItem() - 2]['balance'] : null;
    $monthName = $period->format('F');
    // A balance the way ledgers write it: the amount, then Dr (they owe us) or Cr (we owe them / advance).
    $drcr = fn (float $v) => fmt_num(abs($v)).' '.($v < 0 ? 'Cr' : 'Dr');
    $tones = ['mute' => 'bg-sunk text-ink', 'warn' => 'bg-warn-soft text-warn', 'ok' => 'bg-ok-soft text-ok', 'info' => 'bg-soft text-softfg'];
@endphp
<x-layouts.app title="Ledger" description="Each distributor's and direct customer's account: invoices, return invoices, credit notes and payments.">
    <x-page-header title="Ledger" sub="What each distributor and direct customer owes today: invoices (including both taxes) less return invoices, credit notes and payments. Check a distributor’s statement against theirs at month end." />

    {{-- Today's position, plus what the chosen month added: a December payment shows when December is picked --}}
    <div class="no-print grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3.5">
        <x-kpi label="Outstanding today" :value="fmt_rs($accounts->sum(fn ($a) => $balances[$a->key()] ?? 0))" :note="$accounts->filter(fn ($a) => ($balances[$a->key()] ?? 0) > 0)->count().' of '.$accounts->count().' accounts owe'" />
        <x-kpi :label="'Invoiced in '.$monthName" :value="fmt_rs($m->sum('invoiced'))" note="less returns, incl. both taxes" />
        <x-kpi :label="'Received in '.$monthName" :value="fmt_rs($m->sum('received'))" note="payments recorded" />
    </div>

    <div class="flex flex-wrap items-start gap-5">
        <nav aria-label="Accounts" class="no-print flex w-full max-w-[340px] flex-[1_1_300px] flex-col gap-1 rounded-[20px] bg-surface p-2.5 shadow-[var(--sky-shadow)]">
            @if ($accounts->count() > 8)
                <form method="get" class="px-1 pb-1.5" aria-label="Open an account">
                    <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                    @foreach ($range->query() as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                    <label for="acc-pick" class="sr-only">Open an account</label>
                    <select id="acc-pick" name="account" class="field min-h-10 py-1.5" data-autosubmit data-search>
                        <option value="">Find a distributor or customer…</option>
                        @foreach ($accounts as $a)
                            <option value="{{ $a->key() }}">{{ $a->name() }}{{ $a->isDirectCustomer() ? ' (direct)' : '' }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
            @foreach ($accounts as $d)
                @php($due = $balances[$d->key()] ?? 0)
                @php($isCurrent = $current?->key() === $d->key())
                <a href="{{ route('ledger.index', array_merge(['account' => $d->key(), 'period' => $period->format('Y-m')], $range->query())) }}" @if ($isCurrent) aria-current="page" @endif
                   class="flex min-h-14 items-center justify-between gap-2.5 rounded-[14px] border-2 px-3 py-2.5 text-ink no-underline {{ $isCurrent ? 'border-accent bg-soft' : 'border-transparent hover:bg-sunk' }}">
                    <span class="flex min-w-0 flex-col"><b class="font-bold">{{ $d->name() }}</b><span class="text-[12px] text-muted">{{ $d->sub() }} · {{ isset($lastPaid[$d->key()]) ? 'paid '.\Carbon\Carbon::parse($lastPaid[$d->key()])->format('j M') : 'no payment yet' }}</span></span>
                    @php($dueTone = $owed($due))
                    <x-chip :tone="$dueTone" class="num">{{ $due < 0 ? 'Advance ' : '' }}{{ fmt_num(abs($due)) }}</x-chip>
                </a>
            @endforeach
            <p class="m-0 px-3 py-2 text-[12px] text-muted">Balance due today, Rs. Highest first.</p>
            <a href="{{ route('ledger.balances.export', ['period' => $period->format('Y-m')]) }}" class="btn btn-sm mx-2 mb-1 justify-center"><x-icon name="download" :size="15" /> {{ $period->format('F') }} balances (Excel)</a>
        </nav>

        @if ($current && $s)
            <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
                {{-- Printed statements carry a proper heading --}}
                <div class="hidden print:block">
                    <p class="m-0 text-[18px] font-extrabold">{{ config('pharmic.company') }}</p>
                    <p class="m-0 text-[14px] font-bold">Statement of account: {{ $current->name() }}, {{ $current->sub() }}</p>
                    <p class="m-0 text-[12px]">{{ $range->from->format('d-m-Y') }} to {{ $range->to->format('d-m-Y') }} · printed {{ now()->format('d-m-Y H:i') }} · Dr = owed to {{ config('pharmic.company') }}</p>
                </div>
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 class="m-0 text-[22px] font-extrabold tracking-[-0.015em] print:hidden">{{ $current->name() }} · {{ $range->label() }}</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        <nav class="tabs" aria-label="Year">
                            @foreach (range((int) now()->format('Y') - 2, (int) now()->format('Y')) as $y)
                                <a href="{{ route('ledger.index', ['account' => $current->key(), 'year' => $y, 'period' => $period->format('Y-m')]) }}" class="tab" @if ($range->isYear() && $y === $year) aria-current="page" @endif>{{ $y }}</a>
                            @endforeach
                        </nav>
                        <x-print-button class="btn-sm" label="Print statement" />
                        <a href="{{ route('ledger.export', $rangeQuery()) }}" class="btn btn-sm"><x-icon name="download" :size="15" /> Statement (Excel)</a>
                        @if ($canRecord)<a href="#pay-form" data-drawer="#pay-form" class="btn btn-primary btn-sm">+ Record payment</a>@endif
                    </div>
                </div>

                {{-- Any from–to range, down to a single day, e.g. to check against a distributor's own statement --}}
                <form method="get" action="{{ route('ledger.index') }}" class="flex flex-wrap items-end gap-2" aria-label="Statement dates">
                    <input type="hidden" name="account" value="{{ $current->key() }}">
                    <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                    <div class="flex flex-col gap-1">
                        <label for="st-from" class="label">From</label>
                        <input id="st-from" type="date" name="from" value="{{ $range->from->toDateString() }}" class="field min-h-9 w-auto py-1" required>
                    </div>
                    <div class="flex flex-col gap-1">
                        <label for="st-to" class="label">To</label>
                        <input id="st-to" type="date" name="to" value="{{ $range->to->toDateString() }}" class="field min-h-9 w-auto py-1" required>
                    </div>
                    <button class="btn btn-sm">Show</button>
                    <a href="{{ route('ledger.index', ['account' => $current->key(), 'period' => $period->format('Y-m'), 'from' => now()->toDateString(), 'to' => now()->toDateString()]) }}" class="btn btn-sm">Today</a>
                    <a href="{{ route('ledger.index', ['account' => $current->key(), 'period' => $period->format('Y-m'), 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]) }}" class="btn btn-sm">This month</a>
                </form>

                <div class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-2.5">
                    <x-kpi label="Opening balance" :value="$drcr($s['opening'])" :note="$openingNote" />
                    <x-kpi label="Sales (debit)" :value="fmt_rs($s['debit'])" note="incl. sales tax and WHT" />
                    <x-kpi label="Received (credit)" :value="fmt_rs($s['credit'])" :note="'paid '.fmt_num($s['paid']).' · claims '.fmt_num($s['claims']).' · returns '.fmt_num($s['returns'])" />
                    <x-kpi :label="$closingLabel" :value="$drcr($s['closing'])" :note="$closingNote" />
                </div>

                <section class="card" aria-labelledby="stmt-h">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="stmt-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c1)"><x-icon name="book" /></span>Statement</h2>
                    </div>
                    <div class="table-wrap">
                        <table class="data">
                            <thead>
                            <tr>
                                <th scope="col">Date</th><th scope="col">Type</th><th scope="col">Narration</th><th scope="col" class="r">Debit</th><th scope="col" class="r">Credit</th><th scope="col" class="r">Balance</th>
                                @if ($canRemove)<th scope="col" class="no-print"><span class="sr-only">Actions</span></th>@endif
                            </tr>
                            </thead>
                            <tbody>
                            <tr>
                                <td class="whitespace-nowrap tabular-nums">{{ $broughtForward === null ? $range->from->format('d-m-Y') : '' }}</td>
                                <td></td>
                                <td class="font-semibold">{{ $broughtForward === null ? 'Opening balance' : 'Brought forward from page '.($entries->currentPage() - 1) }}</td>
                                <td class="r"></td><td class="r"></td>
                                <td class="r whitespace-nowrap font-bold">{{ $drcr($broughtForward ?? $s['opening']) }}</td>
                                @if ($canRemove)<td class="no-print"></td>@endif
                            </tr>
                            @foreach ($entries as $r)
                                <tr>
                                    <td class="whitespace-nowrap tabular-nums">{{ $r['date']->format('d-m-Y') }}</td>
                                    <td><span class="inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-[12px] font-bold {{ $tones[$r['tone']] ?? $tones['mute'] }}">{{ $r['type'] }}</span></td>
                                    <td class="min-w-[260px]">
                                        @if ($r['kind'] === 'invoice')
                                            <a href="{{ route('invoices.print', $r['invoice_id']) }}" target="_blank" rel="noopener" class="font-semibold">{{ $r['number'] }}</a>
                                        @else
                                            <span class="font-semibold">{{ $r['number'] }}</span>
                                        @endif
                                        @if ($r['detail'])<span class="block text-[12px] text-muted">{{ $r['detail'] }}</span>@endif
                                    </td>
                                    <td class="r">{{ $r['debit'] ? fmt_num($r['debit']) : '' }}</td>
                                    <td class="r text-ok">{{ $r['credit'] ? fmt_num($r['credit']) : '' }}</td>
                                    <td class="r whitespace-nowrap font-bold">{{ $drcr($r['balance']) }}</td>
                                    @if ($canRemove)
                                        <td class="no-print text-right">
                                            @if ($r['kind'] === 'payment')
                                                <form method="post" action="{{ route('ledger.payments.destroy', $r['payment_id']) }}" data-ajax data-confirm="Remove this {{ strtolower($r['type']) }} of {{ fmt_rs($r['credit']) }} from the ledger?">
                                                    @csrf
                                                    @method('delete')
                                                    <button class="btn btn-sm">Remove</button>
                                                </form>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                            </tbody>
                            <tfoot>
                            <tr>
                                <td></td><td></td><td>Total · {{ $closingLabel }}</td>
                                <td class="r">{{ fmt_num($s['debit']) }}</td><td class="r">{{ fmt_num($s['credit']) }}</td><td class="r whitespace-nowrap">{{ $drcr($s['closing']) }}</td>
                                @if ($canRemove)<td class="no-print"></td>@endif
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                    {{ $entries->links() }}
                    @if (! $s['rows'])
                        <x-empty>No invoices or payments for {{ $current->name() }} {{ $range->isYear() ? 'in' : 'on' }} {{ $range->label() }}.</x-empty>
                    @endif
                </section>

                @if ($canRecord)
                    <section id="pay-form" class="card" aria-labelledby="pay-h" data-drawer-source>
                        <h2 id="pay-h" class="card-title">Record a payment or claim from {{ $current->name() }}</h2>
                        <form method="post" action="{{ route('ledger.payments.store') }}" class="grid gap-4 sm:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
                            @csrf
                            <input type="hidden" name="account" value="{{ $current->key() }}">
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
                                <input id="p-date" name="paid_on" type="date" required max="{{ now()->toDateString() }}" value="{{ old('paid_on', now()->toDateString()) }}" class="field">
                            </div>
                            <div class="flex flex-col gap-1.5">
                                <label for="p-amount" class="label">Amount, Rs</label>
                                <input id="p-amount" name="amount" type="number" required min="1" step="0.01" inputmode="decimal" value="{{ old('amount') }}" class="field num">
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
