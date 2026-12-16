@php
    use App\Modules\Ledger\Models\Payment;
    $s = $statement;
    $owed = fn (float $v) => $v > 0 ? 'warn' : ($v < 0 ? 'info' : 'ok');
    $closingLabel = $s && $s['closing'] < 0 ? 'Paid in advance' : 'Balance due';
    $closingNote = $year == now()->format('Y') ? 'Today' : '31 Dec '.$year;
    $m = collect($month);
    // The statement pages through the year; a later page starts from the balance brought forward.
    $entries = $s ? \App\Support\Paginate::collection($s['rows'], 50, 'entries_page', 'statement') : null;
    $broughtForward = $entries && $entries->currentPage() > 1 ? $s['rows'][$entries->firstItem() - 2]['balance'] : null;
    $monthName = $period->format('F');
@endphp
<x-layouts.app title="Ledger" description="Each distributor's and direct customer's account: invoices, return invoices, credit notes and payments.">
    <x-page-header title="Ledger and payments" sub="Choose an account to see its statement and payments. The largest balances appear first." />

    {{-- Today's position, plus what the chosen month added: a December payment shows when December is picked --}}
    <div class="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3.5">
        <x-kpi label="Outstanding today" :value="fmt_rs($accounts->sum(fn ($a) => $balances[$a->key()] ?? 0))" :note="$accounts->filter(fn ($a) => ($balances[$a->key()] ?? 0) > 0)->count().' of '.$accounts->count().' accounts owe'" />
        <x-kpi :label="'Invoiced in '.$monthName" :value="fmt_rs($m->sum('invoiced'))" note="less returns, incl. both taxes" />
        <x-kpi :label="'Received in '.$monthName" :value="fmt_rs($m->sum('received'))" note="payments recorded" />
    </div>

    <div class="flex flex-wrap items-start gap-5">
        <nav aria-label="Accounts" class="flex w-full xl:max-w-[340px] xl:flex-[1_1_300px] flex-col gap-1 rounded-[20px] bg-surface p-2.5 shadow-[var(--sky-shadow)]">
            @if ($accounts->count() > 1)
                <label class="js-account-search p-1">
                    <span class="sr-only">Find an account</span>
                    <input class="field" type="search" placeholder="Find a customer or distributor" data-find-account>
                </label>
            @endif
            <div class="max-h-52 overflow-y-auto xl:max-h-[60vh]" data-account-list>
                @foreach ($accounts as $d)
                    @php($due = $balances[$d->key()] ?? 0)
                    @php($isCurrent = $current?->key() === $d->key())
                    <a data-account-name="{{ $d->name().' '.$d->sub() }}" href="{{ route('ledger.index', ['account' => $d->key(), 'year' => $year, 'period' => $period->format('Y-m')]) }}" @if ($isCurrent) aria-current="page" @endif
                       class="flex min-h-14 items-center justify-between gap-2.5 rounded-[14px] border-2 px-3 py-2.5 text-ink no-underline {{ $isCurrent ? 'border-accent bg-soft' : 'border-transparent hover:bg-sunk' }}">
                        <span class="flex min-w-0 flex-col"><b class="font-bold">{{ $d->name() }}</b><span class="text-[12px] text-muted">{{ $d->sub() }} · {{ isset($lastPaid[$d->key()]) ? 'paid '.\Carbon\Carbon::parse($lastPaid[$d->key()])->format('j M') : 'no payment yet' }}</span></span>
                        @php($dueTone = $owed($due))
                        <x-chip :tone="$dueTone" class="num">{{ $due < 0 ? 'Advance ' : '' }}{{ fmt_num(abs($due)) }}</x-chip>
                    </a>
                @endforeach
                <p class="m-2 text-sm text-muted" role="status" data-account-empty hidden>No matching accounts. Try a shorter name.</p>
            </div>
            <p class="m-0 px-3 py-2 text-xs text-muted">Balances today in rupees</p>
            <a href="{{ route('ledger.balances.export', ['period' => $period->format('Y-m')]) }}" class="btn btn-sm mx-2 mb-1 justify-center"><x-icon name="download" :size="15" /> {{ $period->format('F') }} balances (CSV)</a>
        </nav>

        @if ($current && $s)
            <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 class="m-0 text-[22px] font-extrabold tracking-[-0.015em]">{{ $current->name() }}</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        <nav class="tabs" aria-label="Year">
                            @foreach (range((int) now()->format('Y') - 2, (int) now()->format('Y')) as $y)
                                <a href="{{ route('ledger.index', ['account' => $current->key(), 'year' => $y, 'period' => $period->format('Y-m')]) }}" class="tab" @if ($y === $year) aria-current="page" @endif>{{ $y }}</a>
                            @endforeach
                        </nav>
                        <a href="{{ route('ledger.export', ['account' => $current->key(), 'year' => $year]) }}" class="btn btn-sm"><x-icon name="download" :size="15" /> Statement (CSV)</a>
                        @if (auth()->user()->can('invoices.view') && auth()->user()->can('invoices.issue'))
                            <a class="btn btn-sm" href="{{ route('invoices.index', ['period' => $period->format('Y-m'), 'account' => $current->key(), 'new' => 1]) }}"><x-icon name="receipt" :size="15" /> New invoice</a>
                        @endif
                        @if ($canRecord)<a href="#pay-form" data-drawer="#pay-form" class="btn btn-primary btn-sm">+ Record payment</a>@endif
                    </div>
                </div>

                <div class="balance-strip">
                    <div>
                        <span>{{ $closingLabel }} &middot; {{ $closingNote }}</span>
                        <b>{{ fmt_rs(abs($s['closing'])) }}</b>
                    </div>
                    <details class="fold">
                        <summary>How this balance is calculated</summary>
                        <dl class="m-0 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm">
                            <dt>Balance on 1 Jan {{ $year }}</dt><dd>{{ fmt_rs($s['opening']) }}</dd>
                            <dt>Plus invoices with tax</dt><dd>{{ fmt_rs($s['debit']) }}</dd>
                            <dt>Less payments, returns and credits</dt><dd>{{ fmt_rs($s['credit']) }}</dd>
                        </dl>
                    </details>
                </div>

                <section class="card" aria-labelledby="stmt-h">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="stmt-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c1)"><x-icon name="book" /></span>Statement for {{ $year }}</h2>
                    </div>
                    <div class="table-wrap">
                        <table class="data">
                            <thead>
                            <tr>
                                <th scope="col">Date</th><th scope="col">Entry</th><th scope="col" class="r">Charged (Rs)</th><th scope="col" class="r">Paid or credited (Rs)</th><th scope="col" class="r">Balance Rs</th>
                                @if ($canRemove)<th scope="col"><span class="sr-only">Actions</span></th>@endif
                            </tr>
                            </thead>
                            <tbody>
                            <tr>
                                <td class="text-muted tabular-nums">{{ $broughtForward === null ? '1 Jan' : '' }}</td>
                                <td class="font-semibold">{{ $broughtForward === null ? 'Opening balance' : 'Brought forward from page '.($entries->currentPage() - 1) }}</td>
                                <td class="r"></td><td class="r"></td>
                                <td class="r font-bold">{{ fmt_num($broughtForward ?? $s['opening']) }}</td>
                                @if ($canRemove)<td></td>@endif
                            </tr>
                            @foreach ($entries as $r)
                                <tr>
                                    <td class="whitespace-nowrap text-muted tabular-nums">{{ $r['date']->format('j M') }}</td>
                                    <td>
                                        @if ($r['kind'] === 'invoice')
                                            <a href="{{ route('invoices.print', $r['invoice_id']) }}" target="_blank" rel="noopener" class="font-semibold">{{ $r['what'] }}</a>
                                        @else
                                            <span class="font-semibold">{{ $r['what'] }}</span>
                                        @endif
                                        @if ($r['detail'])<span class="block text-[12px] text-muted">{{ $r['detail'] }}</span>@endif
                                    </td>
                                    <td class="r">{{ $r['debit'] ? fmt_num($r['debit']) : '' }}</td>
                                    <td class="r text-ok">{{ $r['credit'] ? fmt_num($r['credit']) : '' }}</td>
                                    <td class="r font-bold">{{ fmt_num($r['balance']) }}</td>
                                    @if ($canRemove)
                                        <td class="text-right">
                                            @if ($r['kind'] === 'payment')
                                                <form method="post" action="{{ route('ledger.payments.destroy', $r['payment_id']) }}" data-ajax data-confirm="Remove this payment of {{ fmt_rs($r['credit']) }} from the ledger?">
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
                                <td></td><td>{{ $closingLabel }}</td>
                                <td class="r">{{ fmt_num($s['debit']) }}</td><td class="r">{{ fmt_num($s['credit']) }}</td><td class="r">{{ fmt_num($s['closing']) }}</td>
                                @if ($canRemove)<td></td>@endif
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                    {{ $entries->links() }}
                    @if (! $s['rows'])
                        <x-empty>No invoices or payments for {{ $current->name() }} in {{ $year }} yet.</x-empty>
                    @endif
                </section>

                @if ($canRecord)
                    <section id="pay-form" class="card" aria-labelledby="pay-h" data-drawer-source>
                        <h2 id="pay-h" class="card-title">Record a payment from {{ $current->name() }}</h2>
                        <form method="post" action="{{ route('ledger.payments.store') }}" class="grid gap-4 sm:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
                            @csrf
                            <input type="hidden" name="account" value="{{ $current->key() }}">
                            <x-transaction-date id="p-date" name="paid_on" label="Date received" :period="$period" />
                            <div class="flex flex-col gap-1.5">
                                <label for="p-amount" class="label">Amount received (Rs)</label>
                                <input id="p-amount" name="amount" type="number" required min="1" step="0.01" inputmode="decimal" value="{{ old('amount') }}" class="field num">
                            </div>
                            <div class="flex flex-col gap-1.5">
                                <label for="p-method" class="label">Payment method</label>
                                <select id="p-method" name="method" class="field">
                                    @foreach (\App\Modules\Ledger\Enums\PaymentMethod::options() as $key => $label)
                                        <option value="{{ $key }}" @selected(old('method', 'bank') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <details class="fold sm:col-span-full" @if (old('reference') || old('note')) open @endif>
                                <summary>Transaction number or note (optional)</summary>
                                <div class="flex flex-col gap-1.5">
                                    <label for="p-ref" class="label">Cheque / transaction no.</label>
                                    <input id="p-ref" name="reference" maxlength="100" value="{{ old('reference') }}" class="field">
                                </div>
                                <div class="flex flex-col gap-1.5 sm:col-span-full">
                                    <label for="p-note" class="label">Note</label>
                                    <input id="p-note" name="note" maxlength="255" value="{{ old('note') }}" class="field">
                                </div>
                            </details>
                            <div class="sm:col-span-full"><button class="btn btn-primary">Record payment</button></div>
                        </form>
                    </section>
                @endif

            </div>
        @endif
    </div>
</x-layouts.app>
