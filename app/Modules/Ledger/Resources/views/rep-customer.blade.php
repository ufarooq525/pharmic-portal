@php
    $month = ['period' => $period->format('Y-m')];
    $dates = ['from' => $range->from->toDateString(), 'to' => $range->to->toDateString()];
    $format = fn (int $paisa) => fmt_rs(abs($paisa) / 100, 2).($paisa < 0 ? ' Cr' : ' Dr');
    $rs = fn (int $paisa) => fmt_rs(abs($paisa) / 100, 2);
    $returnFilters = array_filter(request()->only(['search','collector','per_page','single','outstanding','activity','page']), fn ($v) => is_scalar($v) && filled($v));
    $fromActivity = request()->boolean('activity');
    $back = $month + $dates + ['rep' => $rep, 'view' => $fromActivity ? 'activity' : 'customers'] + $returnFilters;
    if (request()->boolean('single')) {
        $back['customer'] = $customer->id;
    }
    unset($back['single'], $back['activity']);
    $accountUrl = route('ledger.index', $month + $dates + ['account' => 'c:'.$customer->id]);
@endphp
<x-layouts.app :title="$repName.' · '.$customer->name">
    <x-page-header :title="$customer->billingLabel()" :sub="'Medical rep ledger · '.$repName.' · '.$range->label()">
        <a class="btn" href="{{ route('ledger.direct', $back) }}">← {{ $fromActivity ? 'Rep activity' : 'Rep customers' }}</a>
        <a class="btn" href="{{ $accountUrl }}">Customer statement</a>
        @include('ledger::_rep-pdf', [
            'pdfUrl' => route('ledger.rep-customer', [$rep, $customer] + $month + $dates),
            'pdfNote' => 'Includes this rep’s entries and the closing balance for the whole account.',
        ])
    </x-page-header>

    <button type="button" class="btn register-filter-toggle" aria-controls="register-filters" aria-expanded="false">Change dates <span aria-hidden="true">▾</span></button>
    <form id="register-filters" method="get" action="{{ route('ledger.rep-customer', [$rep, $customer]) }}" class="card rep-filters rep-dates" aria-label="Customer ledger dates">
        @foreach ($month + $returnFilters as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        @foreach ($dates as $key => $date)
            <div class="min-w-0">
                <label for="rep-ledger-{{ $key }}" class="label">{{ ucfirst($key) }}</label>
                <input id="rep-ledger-{{ $key }}" type="date" name="{{ $key }}" value="{{ $date }}" class="field mt-1" required>
            </div>
        @endforeach
        <div class="rep-apply">
            <button class="btn btn-primary">Show ledger</button>
            <a href="{{ route('ledger.rep-customer', [$rep, $customer] + $month + $returnFilters) }}">{{ $period->format('M Y') }}</a>
        </div>
    </form>

    <div class="rep-ledger-summary rep-customer-summary">
        <div class="rep-focus"><span>Due on this rep’s invoices</span><strong>{{ $format($statement['closing']) }}</strong><small>Through {{ $range->to->format('j M Y') }}</small></div>
        <div><span>Opening balance</span><strong>{{ $format($statement['opening']) }}</strong><small>On {{ $range->from->format('j M Y') }}</small></div>
        <div><span>Invoiced</span><strong>{{ $rs($statement['debit']) }}</strong><small>This rep’s share with tax</small></div>
        <div><span>Credits</span><strong>{{ $rs($statement['credit']) }}</strong><small>Matched receipts and credit notes</small></div>
    </div>

    <details class="rep-ledger-breakdown rounded-2xl border border-line bg-surface px-4">
        <summary class="cursor-pointer py-4 font-bold">Full customer balance · {{ $format($reconcile['balance']) }} · {{ $range->to->format('j M Y') }}</summary>
        <p class="mt-0 text-sm text-muted">This includes every rep and any amounts held on the customer’s account.</p>
        <div class="table-wrap mb-4">
            <table class="data">
                <tbody>
                    @foreach ($reconcile['reps'] as $id => $due)
                        <tr @class(['font-bold' => (int) $id === $rep])>
                            <td>
                                @if ((int) $id === $rep)
                                    {{ $repName }} · This ledger
                                @else
                                    <a href="{{ route('ledger.rep-customer', [$id, $customer] + $month + $dates) }}">{{ $reps[$id] ?? 'Unassigned' }}</a>
                                @endif
                            </td>
                            <td class="r">{{ $format($due) }}</td>
                        </tr>
                    @endforeach
                    @if ($reconcile['opening'] !== 0)<tr><td>Opening balance from before the portal</td><td class="r">{{ $format($reconcile['opening']) }}</td></tr>@endif
                    @if ($reconcile['unmatched'] !== 0)<tr><td>Payments not matched to invoices</td><td class="r">{{ $format(-$reconcile['unmatched']) }}</td></tr>@endif
                    @if ($reconcile['other'] !== 0)<tr><td>Claims, unlinked returns and other entries</td><td class="r">{{ $format($reconcile['other']) }}</td></tr>@endif
                </tbody>
                <tfoot><tr><td>Customer account balance</td><td class="r">{{ $format($reconcile['balance']) }}</td></tr></tfoot>
            </table>
        </div>
    </details>
    @if ($reconcile['unmatched'] > 0)
        <p class="m-0 rounded-xl bg-soft px-4 py-3 text-sm text-softfg">
            <b>{{ $rs($reconcile['unmatched']) }} unmatched on {{ $range->to->format('j M Y') }}.</b>
            These receipts already reduced the account balance. They reduce a rep’s due only when matched to that rep’s invoices.
            <a class="font-bold" href="{{ $accountUrl }}">Review customer statement</a>
        </p>
    @endif

    <section class="card" aria-labelledby="rep-ledger-h">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="rep-ledger-h" class="card-title">Ledger · {{ $statement['rows']->count() }} {{ \Illuminate\Support\Str::plural('entry', $statement['rows']->count()) }}</h2>
            <span class="text-muted text-[13px]">Dr means due · Cr means in credit</span>
        </div>
        <p class="m-0 text-muted text-[13px]">Amounts include tax. A receipt counts here once it is matched to this rep’s invoices.</p>
        @if ($statement['rows']->isNotEmpty() || $statement['opening'] !== 0)
            <div class="table-wrap">
                <table class="data" data-cards="1 2 3 4 5 6">
                    <thead><tr>
                        <th scope="col">Date / entry</th><th scope="col">Details</th><th scope="col">Collector</th>
                        <th scope="col" class="r">Debit</th><th scope="col" class="r">Credit</th><th scope="col" class="r">Balance</th>
                    </tr></thead>
                    <tbody>
                        <tr><td>{{ $range->from->format('d-m-Y') }} <b class="block">Opening balance</b></td><td></td><td></td><td class="r">—</td><td class="r">—</td><td class="r font-bold">{{ $format($statement['opening']) }}</td></tr>
                        @foreach ($statement['rows'] as $e)
                            <tr>
                                <td>{{ \Carbon\CarbonImmutable::parse($e->date)->format('d-m-Y') }}
                                    <span class="block text-[13px]">{{ \App\Modules\Ledger\Repositories\LedgerRepository::TYPES[$e->type] }}</span>
                                    @if ($e->type !== 'payment' && auth()->user()->can('invoices.view'))
                                        <a class="font-bold" href="{{ route('invoices.print', $e->id) }}" target="_blank" rel="noopener">{{ $e->reference }}</a>
                                    @else
                                        <b>{{ $e->reference ?: 'Entry #'.$e->id }}</b>
                                    @endif
                                </td>
                                <td>{{ $e->detail ?? '—' }}</td>
                                <td>{{ $e->collector ?? '—' }}</td>
                                <td class="r">{{ $e->debit ? fmt_num($e->debit / 100, 2) : '—' }}</td>
                                <td class="r text-ok">{{ $e->credit ? fmt_num($e->credit / 100, 2) : '—' }}</td>
                                <td class="r font-bold">{{ $format($e->balance) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td>Closing balance</td><td></td><td></td><td class="r">{{ fmt_num($statement['debit'] / 100, 2) }}</td><td class="r">{{ fmt_num($statement['credit'] / 100, 2) }}</td><td class="r">{{ $format($statement['closing']) }}</td></tr></tfoot>
                </table>
            </div>
        @else
            <x-empty>No sales by {{ $repName }} to this customer through {{ $range->to->format('d M Y') }}.</x-empty>
        @endif
    </section>
</x-layouts.app>
