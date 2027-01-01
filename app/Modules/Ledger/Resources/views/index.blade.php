@php
    $s = $statement;
    $location = $current->isDirectCustomer() ? $current->customer->area : $current->distributor->city;
    $profile = $current->customer ?? $current->distributor;
    // A statement that ends before today shows the balance on its last day, not today's (the list shows today's).
    $endsEarlier = $range->to->lt(today());
    $closingLabel = ($s['closing'] < 0 ? 'Paid in advance' : ($s['closing'] == 0 ? 'Settled' : 'Outstanding')).($endsEarlier ? ' on '.$range->to->format('j M Y') : '');
    $periodQuery = ['period' => $period->format('Y-m')];
    $accountQuery = $periodQuery + ['account' => $current->key()];
    $backQuery = $periodQuery + request()->only(['search','type','area','category','balance','status','sort','direction','page','per_page']);
    $statementQuery = $backQuery + $accountQuery;
    $rangeQuery = in_array($preset, ['month','last','all'], true) ? ['range' => $preset] : $range->query();
    $entries = \App\Support\Paginate::collection($s['rows'], 50, 'entries_page', 'statement');
    $broughtForward = $entries->currentPage() > 1 && ! $entry ? $s['rows'][$entries->firstItem() - 2]['balance'] : null;
    $drcr = fn (float $v) => fmt_num(abs($v), $v == round($v) ? 0 : 2).' '.($v < 0 ? 'Cr' : 'Dr');
    $tones = ['mute' => 'bg-sunk text-ink', 'warn' => 'bg-warn-soft text-warn', 'ok' => 'bg-ok-soft text-ok', 'info' => 'bg-soft text-softfg'];
@endphp
<x-layouts.app :title="$current->name().' · Accounts ledger'">
    <div class="book-head statement-head no-print">
        <div>
            <a href="{{ route('ledger.index', $backQuery) }}" class="font-bold">← Accounts ledger</a>
            <h1>{{ $current->name() }}</h1>
            <p>{{ $current->customer?->code ?: $current->key() }} · {{ $current->isDirectCustomer() ? 'Direct customer' : 'Distributor' }}
                @foreach ($profile->ledger_categories ?? [] as $category) · {{ $category }} @endforeach
                · {{ $profile->ledger_active ? 'Active' : 'Inactive' }}
                @if ($location) · {{ $location }} @endif
                @if ($profile->phone) · {{ $profile->phone }} @endif
                · Account created {{ fmt_timestamp($profile->created_at) }}
            </p>
        </div>
        <div class="book-actions">
            @if ($canRecord)
                <a href="#pay-form" data-drawer="#pay-form" class="btn btn-primary">Record payment</a>
            @endif
            @if ($canRecord || $current->isDirectCustomer() || auth()->user()->canAny(['invoices.issue', $current->profilePermission()]))
                <button type="button" class="btn" popovertarget="account-actions">More actions <span aria-hidden="true">▾</span></button>
                <div popover id="account-actions" class="row-menu">
                    @if ($canRecord)
                        <a href="#pay-form" data-drawer="#pay-form" data-claim class="menu-item">Record claim</a>
                    @endif
                    @if ($current->isDirectCustomer())
                        <a class="menu-item" href="{{ route('ledger.direct', $periodQuery + ['customer'=>$current->customer->id,'from'=>$range->from->toDateString(),'to'=>$range->to->toDateString()]) }}">Sales by rep</a>
                    @endif
                    @can('invoices.issue')
                        <a href="{{ route('invoices.index', $accountQuery + ['new' => 1]) }}#new-invoice" class="menu-item">Create invoice</a>
                        <a href="{{ route('invoices.index', $accountQuery + ['kind' => 'return']) }}#new-invoice" class="menu-item">Record return</a>
                    @endcan
                    @can($current->profilePermission())
                        <a class="menu-item" data-drawer="#ledger-profile" href="#ledger-profile">Edit account details</a>
                    @endcan
                </div>
            @endif
        </div>
    </div>
    @can($current->profilePermission())
        @include('ledger::_profile')
    @endcan
    <div class="statement-panel flex min-w-0 flex-col gap-4">
        <div class="hidden print:block">
            <x-letterhead />
            <h2>Statement of account · {{ $current->name() }} · {{ $current->customer?->code ?: $current->key() }}</h2>
            <p>{{ $preset === 'all' ? 'All history' : $range->label() }} · Printed {{ now()->format('d-m-Y H:i') }}</p>
        </div>
        <div class="book-toolbar statement-tools">
            <h2 class="card-title">{{ $preset === 'all' ? 'All history' : $range->label() }}</h2>
            <x-print-export :export="route('ledger.export', $accountQuery + $rangeQuery + ['entry' => $entry])" export-label="Export statement (CSV)" print-label="Print statement" />
            <button type="button" class="btn register-filter-toggle" aria-expanded="{{ $preset === 'custom' ? 'true' : 'false' }}" aria-controls="register-filters">Filters <span aria-hidden="true">▾</span></button>
            <form id="register-filters" method="get" action="{{ route('ledger.index') }}" class="flex flex-wrap items-end gap-2" aria-label="Statement period" data-period-form>
                @foreach ($statementQuery as $key => $value)
                    @if (is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                @endforeach
                <div class="flex flex-col gap-1">
                    <label for="st-range" class="label">Period</label>
                    <select id="st-range" name="range" class="field min-h-9 w-auto py-1" data-native data-period-choice>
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
                <div class="flex flex-col gap-1">
                    <label class="label" for="st-entry">Transaction type</label>
                    <select id="st-entry" name="entry" class="field" data-native data-autosubmit>
                        <option value="">All transactions</option>
                        @foreach ($types as $value => $text)
                            <option value="{{ $value }}" @selected($entry === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button class="btn btn-sm">Show</button></noscript>
            </form>
        </div>
        @if ($endsEarlier || $due != $s['closing'])
            <div class="statement-today no-print">
                <b>Today · {{ fmt_rs(abs($due), 2) }} {{ $due < 0 ? 'paid in advance' : ($due == 0 ? 'settled' : 'outstanding') }}</b>
                @if ($endsEarlier)<span>Entries after {{ $range->to->format('j M Y') }} are not in this statement.</span>@endif
                @if ($preset !== 'all')<a href="{{ route('ledger.index', $statementQuery + ['range'=>'all']) }}">View all history</a>@endif
            </div>
        @endif
        <div class="book-stats book-totals">
            <div class="book-focus"><span>{{ $closingLabel }}</span><strong>{{ fmt_rs(abs($s['closing']), 2) }}</strong></div>
            <div><span>Opening balance</span><strong>{{ $drcr($s['opening']) }}</strong></div>
            <div><span>Sales incl. taxes</span><strong>{{ fmt_rs($s['sales'], 2) }}</strong></div>
            <div><span>Payments</span><strong>{{ fmt_rs($s['paid'], 2) }}</strong></div>
            <div><span>Returns</span><strong>{{ fmt_rs($s['goodsReturned'], 2) }}</strong></div>
            <div><span>Claims</span><strong>{{ fmt_rs($s['claims'], 2) }}</strong></div>
            <div><span>Credit notes</span><strong>{{ fmt_rs($s['creditNotes'], 2) }}</strong></div>
        </div>
        @if ($canRecord && $unmatched->isNotEmpty())
            @include('ledger::_unmatched')
        @endif
        @if ($entry)
            <p class="book-info m-0 text-sm">Showing {{ $types[$entry] }} entries only. Totals and running balances include all transactions in this period.
                <a class="no-print font-bold" href="{{ route('ledger.index', $statementQuery + $rangeQuery) }}">Show all transactions</a>
            </p>
        @endif
        <section id="statement" class="card stmt-compact" aria-labelledby="stmt-h" data-stmt>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="stmt-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c1)"><x-icon name="book" /></span>Statement</h2>
                <label class="no-print flex items-center gap-2 text-[13px] font-bold"><input type="checkbox" class="size-4 accent-[var(--sky-accent)]" data-stmt-details> Show details</label>
            </div>
            <p class="m-0 text-[13px] text-muted">Payment matches through {{ $range->to->format('d-m-Y') }} · Dr = accounts owe us · Cr = paid in advance · Sales include sales tax and WHT.</p>
            <div class="table-wrap">
                <table class="data stmt-table">
                    <thead>
                    <tr>
                        <th scope="col">Date</th><th scope="col">Type</th><th scope="col">Reference / Narration</th><th scope="col" class="r">Debit (Rs)</th><th scope="col" class="r">Credit (Rs)</th><th scope="col" class="r">Balance (Rs)</th>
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
                                @if ($r['kind'] === 'invoice' && auth()->user()->can('invoices.view'))
                                    <a href="{{ route('invoices.print', $r['invoice_id']) }}" target="_blank" rel="noopener" class="font-semibold">{{ $r['number'] }}</a>
                                @else
                                    <span class="font-semibold">{{ $r['number'] }}</span>
                                @endif
                                <span class="block text-[12px] text-muted">Created {{ fmt_timestamp($r['created_at']) }}</span>
                                @if (isset($r['invoice_id'], $bills[$r['invoice_id']]))
                                    @php
                                        $bill = $bills[$r['invoice_id']];
                                    @endphp
                                    <span class="block text-[13px] font-semibold">{{ $bill['status'] }} · Matched {{ fmt_rs($bill['paid']/100,2) }} · Due {{ fmt_rs($bill['due']/100,2) }}</span>
                                @elseif ($r['entry'] === 'invoice' && $r['debit'] > 0)
                                    <span class="block text-[13px] text-muted">Cancelled · Any matched payment is back on account</span>
                                @elseif (isset($r['payment_id'],$receipts[$r['payment_id']]))
                                    @foreach ($receipts[$r['payment_id']]['matches'] as $link)
                                        <span class="block text-[13px]">Matched {{ fmt_rs($link->paid/100,2) }} to {{ $link->number }} on {{ \Carbon\CarbonImmutable::parse($link->applied_on)->format('d-m-Y') }}</span>
                                    @endforeach
                                    @if ($receipts[$r['payment_id']]['free'])
                                        <span class="block text-[13px] text-warn">{{ fmt_rs($receipts[$r['payment_id']]['free']/100,2) }} unmatched</span>
                                    @endif
                                @endif
                                @if ($r['detail'])
                                    {{-- Compact: the first part (units, or the payment's method); the rest under "Show details". Print shows all. --}}
                                    @php
                                        [$head, $rest] = array_pad(explode(' · ', $r['detail'], 2), 2, null);
                                    @endphp
                                    <span class="block text-[13px] text-muted">{{ $head }}@if ($rest)<span class="stmt-detail"> · {{ $rest }}</span>@endif</span>
                                @endif
                            </td>
                            <td class="r" data-label="Debit">{{ $r['debit'] ? fmt_price($r['debit']) : '' }}</td>
                            <td class="r text-ok" data-label="Credit">{{ $r['credit'] ? fmt_price($r['credit']) : '' }}</td>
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
                        <td></td><td></td><td class="stmt-narration">{{ $entry ? 'All types' : 'Total' }} · {{ $closingLabel }}</td>
                        <td class="r" data-label="Debit">{{ fmt_price($s['debit']) }}</td><td class="r" data-label="Credit">{{ fmt_price($s['credit']) }}</td><td class="r whitespace-nowrap" data-label="Balance">{{ $drcr($s['closing']) }}</td>
                        @if ($canRemove)<td class="no-print"></td>@endif
                    </tr>
                    </tfoot>
                    @endif
                </table>
            </div>
            {{ $entries->links() }}
            @if (! $s['rows'])
                <x-empty>No matching transactions for {{ $current->name() }} in this period.</x-empty>
                @if ($canRecord)
                    <a class="btn btn-sm self-start" href="#pay-form" data-drawer="#pay-form">Record payment</a>
                @endif
            @endif
        </section>
        @if ($canRecord)
            @include('ledger::_payment')
        @endif
    </div>
</x-layouts.app>
