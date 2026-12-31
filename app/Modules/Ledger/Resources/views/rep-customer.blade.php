@php
    $month = ['period' => $period->format('Y-m')];
    $dates = ['from' => $range->from->toDateString(), 'to' => $range->to->toDateString()];
    $format = fn (int $paisa) => fmt_rs(abs($paisa) / 100, 2).($paisa < 0 ? ' Cr' : ' Dr');
    $rs = fn (int $paisa) => fmt_rs(abs($paisa) / 100, 2);
@endphp
<x-layouts.app :title="$repName.' · '.$customer->name">
    <x-page-header :title="$customer->billingLabel()" :sub="'Medical rep ledger · '.$repName.' · '.$range->label()">
        <a class="btn" href="{{ route('ledger.direct', $month + $dates + ['rep' => $rep]) }}">All {{ $repName }}’s customers</a>
        <a class="btn" href="{{ route('ledger.index', $month + $dates + ['account' => 'c:'.$customer->id]) }}">Customer statement</a>
        <x-pdf-actions :url="request()->fullUrlWithQuery($dates)" />
    </x-page-header>

    <form method="get" action="{{ route('ledger.rep-customer', [$rep, $customer]) }}" class="card direct-filters">
        <input type="hidden" name="period" value="{{ $month['period'] }}">
        @foreach ($dates as $key => $date)
            <div class="min-w-0">
                <label for="rep-ledger-{{ $key }}" class="label">{{ ucfirst($key) }}</label>
                <input id="rep-ledger-{{ $key }}" type="date" name="{{ $key }}" value="{{ $date }}" class="field mt-1" required>
            </div>
        @endforeach
        <div class="col-span-full flex flex-wrap items-center gap-2">
            <button class="btn btn-primary">Show ledger</button>
        </div>
    </form>

    <div class="direct-stats grid grid-cols-2 gap-3 sm:grid-cols-4">
        <x-kpi label="Opening balance" :value="$format($statement['opening'])" :note="'On '.$range->from->format('d M Y')" />
        <x-kpi :label="'Sold by '.$repName" :value="$rs($statement['debit'])" note="This rep’s share of invoices" />
        <x-kpi label="Received" :value="$rs($statement['credit'])" note="Receipts matched to this rep, and credit notes" />
        <x-kpi label="Still due to collect" :value="$format($statement['closing'])" :note="'Through '.$range->to->format('d M Y')" />
    </div>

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

    <section class="card gap-3" aria-labelledby="rep-reconcile-h">
        <h2 id="rep-reconcile-h" class="card-title">Customer balance on {{ $range->to->format('d M Y') }}</h2>
        <div class="table-wrap">
            <table class="data">
                <tbody>
                    @foreach ($reconcile['reps'] as $id => $due)
                        <tr @class(['font-bold' => (int) $id === $rep])><td>Due on {{ $id === 0 ? 'Unassigned' : ($reps[$id] ?? 'Unassigned') }}’s invoices</td><td class="r">{{ $format($due) }}</td></tr>
                    @endforeach
                    @if ($reconcile['opening'] !== 0)<tr><td>Opening balance from before the portal</td><td class="r">{{ $format($reconcile['opening']) }}</td></tr>@endif
                    @if ($reconcile['unmatched'] !== 0)<tr><td>Payments not matched to invoices</td><td class="r">{{ $format(-$reconcile['unmatched']) }}</td></tr>@endif
                    @if ($reconcile['other'] !== 0)<tr><td>Claims, unlinked returns and other entries</td><td class="r">{{ $format($reconcile['other']) }}</td></tr>@endif
                </tbody>
                <tfoot><tr><td>Customer account balance</td><td class="r">{{ $format($reconcile['balance']) }}</td></tr></tfoot>
            </table>
        </div>
        @if ($reconcile['outside'] !== 0)
            <p class="m-0 text-[13px] text-muted">{{ $rs($reconcile['outside']) }} of the account balance is on no rep’s ledger: opening balances, claims, unlinked returns and unmatched payments stay on the customer’s account.
                @if ($reconcile['unmatched'] > 0) Matching the unmatched payments to invoices moves them onto the reps’ ledgers. @endif</p>
        @endif
    </section>
</x-layouts.app>
