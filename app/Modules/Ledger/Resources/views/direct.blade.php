@php
    $month = ['period'=>$period->format('Y-m')];
    $dates = ['from'=>$range->from->toDateString(),'to'=>$range->to->toDateString()];
    $format = fn ($v) => fmt_rs(abs($v),2).($v < 0 ? ' Cr' : ' Dr');
    $byPerson = $rep !== null || $collector !== null;
    $repLabel = fn ($id) => $reps->get($id) ?? 'Unassigned';
@endphp
<x-layouts.app title="Direct sales statement">
    <x-page-header title="Direct sales statement" sub="Direct customers only · {{ $range->label() }}">
        <a class="btn" href="{{ route('ledger.index',$month+['type'=>'customer']) }}">Direct accounts</a>
        <a class="btn" href="{{ route('ledger.index',$month+['type'=>'distributor']) }}">Distributor ledgers</a>
    <x-pdf-actions :url="request()->fullUrlWithQuery($dates)" />
    </x-page-header>
    <form method="get" action="{{ route('ledger.direct') }}" class="card direct-filters">
        <input type="hidden" name="period" value="{{ $month['period'] }}">
        @if ($selected)
            <input type="hidden" name="customer" value="{{ $selected->id }}">
            <div class="min-w-0 max-sm:col-span-2" data-account><b class="block">{{ $selected->billingLabel() }}</b>
                <a class="font-bold" href="{{ request()->fullUrlWithoutQuery(['customer','page']) }}">All direct customers</a></div>
        @else
            <label class="label min-w-0 max-sm:col-span-2">Customer
                <input class="field mt-1" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name, code or area">
            </label>
        @endif
        <label class="label min-w-0">Medical rep
            <select name="rep" class="field mt-1" data-native>
                <option value="">All reps</option>
                @foreach ([0=>'Unassigned']+$reps->all() as $id=>$name)
                    <option value="{{ $id }}" @selected((string)$id===(string)$rep)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label class="label min-w-0">Collected by
            <select name="collector" class="field mt-1" data-native>
                <option value="">All activity</option>
                @foreach ([0=>'Unknown collector']+$collectors->all() as $id=>$name)
                    <option value="{{ $id }}" @selected((string)$id===(string)$collector)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        @foreach ($dates as $key=>$date)
            <div class="min-w-0">
                <label for="direct-{{ $key }}" class="label">{{ ucfirst($key) }}</label>
                <input id="direct-{{ $key }}" type="date" name="{{ $key }}" value="{{ $date }}" class="field mt-1" required>
            </div>
        @endforeach
        <div class="col-span-full flex flex-wrap items-center gap-2">
            <button class="btn btn-primary">Show statement</button>
            <a class="btn" href="{{ route('ledger.direct',$month) }}">Clear filters</a>
            @if ($byPerson)<span class="text-muted">Filtered activity · Balances include all transactions for the selected customers.</span>@endif
        </div>
    </form>

    <div class="direct-stats grid grid-cols-2 gap-3 sm:grid-cols-3">
        <x-kpi label="Opening balance" :value="$format($totals->opening ?? 0)" :note="$selected ? $selected->name : 'Across selected customers'" />
        <x-kpi label="Closing balance" :value="$format($totals->closing ?? 0)" note="Includes claims and advances" />
        <x-kpi class="max-sm:col-span-2" :label="$rep !== null ? 'Due · '.$repLabel($rep) : 'Unpaid invoices'" :value="fmt_rs(($share ?? $shares->sum())/100,2)" :note="'Through '.$range->to->format('d M Y')" />
    </div>

    @if ($repSales)
        <section class="card gap-4" aria-labelledby="rep-sales-h">
            <h2 id="rep-sales-h" class="card-title">{{ $repLabel($rep) }} · sales {{ $range->label() }}</h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <x-kpi label="Direct sales" :value="fmt_rs($repSales['direct'],2)" note="Invoices to direct customers" />
                <x-kpi label="Distributor sales" :value="fmt_rs($repSales['distributor'],2)" note="From distributor files" />
                <x-kpi label="Total sales" :value="fmt_rs($repSales['total'],2)" note="Direct + distributor" />
                <x-kpi label="Collected" :value="fmt_rs($repSales['collected'],2)" note="Receipts matched to this rep" />
            </div>
            @if ($repSales['customers']->isNotEmpty())
                <div class="table-wrap">
                    <table class="data" data-cards="1 4">
                        <thead><tr><th scope="col">Distributor customer</th><th scope="col">Distributor</th><th scope="col" class="r">Units</th><th scope="col" class="r">Net sales (Rs)</th></tr></thead>
                        <tbody>
                        @foreach ($repSales['customers'] as $c)
                            <tr><td>{{ $c['customer'] }}</td><td>{{ $c['distributor'] }}</td><td class="r">{{ fmt_num($c['units']) }}</td><td class="r">{{ fmt_num($c['net'],2) }}</td></tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td>Total</td><td></td><td class="r">{{ fmt_num($repSales['customers']->sum('units')) }}</td><td class="r">{{ fmt_num($repSales['distributor'],2) }}</td></tr></tfoot>
                    </table>
                </div>
            @endif
            <p class="m-0 text-[13px] text-muted">
                Sales are at trade price less discount, before tax. Distributor sales come from confirmed customer-wise files and carry no balance: the distributor owes for its own invoices.
                Collected and Due include tax.
                @if ($repSales['partial']) Distributor files are monthly, so {{ implode(', ', $repSales['partial']) }} {{ count($repSales['partial']) === 1 ? 'is' : 'are' }} left out: choose whole months to include {{ count($repSales['partial']) === 1 ? 'it' : 'them' }}. @endif
                @can('dashboard.view')<a href="{{ route('reports.performance', $month + ['rep' => $rep]) }}">Rep performance</a> breaks these sales down by product and month.@endcan
            </p>
        </section>
    @endif

    @if ($rep !== null)
        <section class="card gap-3" aria-labelledby="rep-due-h">
            <h2 id="rep-due-h" class="card-title">Due by customer · {{ $repLabel($rep) }} · {{ $dueByCustomer->count() }}</h2>
            <p class="m-0 text-[13px] text-muted">Every direct customer {{ $repLabel($rep) }} has invoiced: what they still owe on {{ $repLabel($rep) }}’s invoices through {{ $range->to->format('d M Y') }}, including earlier months, and their last payment to us. Open a customer for their ledger with this rep.</p>
            @if ($dueByCustomer->isNotEmpty())
                <div class="table-wrap">
                    <table class="data" data-cards="1 3 4 5">
                        <thead><tr><th scope="col">Customer</th><th scope="col" class="r">Unpaid invoices</th><th scope="col">Oldest unpaid</th><th scope="col">Last payment</th><th scope="col" class="r">Due (Rs)</th></tr></thead>
                        <tbody>
                        @foreach ($dueByCustomer as $c)
                            <tr>
                                <td><a class="font-bold" href="{{ route('ledger.rep-customer', [$rep, $c->customer_id] + $month + $dates) }}">{{ $c->name }}</a>
                                    <small class="block text-muted">{{ $c->area }}</small></td>
                                <td class="r">{{ $c->invoices }}</td>
                                <td>@if ($c->oldest){{ \Carbon\CarbonImmutable::parse($c->oldest)->format('d-m-Y') }}
                                    <small class="block text-muted">{{ (int) \Carbon\CarbonImmutable::parse($c->oldest)->diffInDays($range->to) }} days</small>@else — @endif</td>
                                <td>@if ($c->last_paid_on){{ \Carbon\CarbonImmutable::parse($c->last_paid_on)->format('d-m-Y') }}
                                    <small class="block text-muted">{{ fmt_rs($c->last_paid / 100, 2) }}</small>@else <span class="text-muted">No payment yet</span> @endif</td>
                                <td class="r font-bold">{{ fmt_num($c->due / 100, 2) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td>Total</td><td class="r">{{ $dueByCustomer->sum('invoices') }}</td><td></td><td></td><td class="r">{{ fmt_num($dueByCustomer->sum('due') / 100, 2) }}</td></tr></tfoot>
                    </table>
                </div>
            @else
                <x-empty>{{ $repLabel($rep) }} has no direct invoices through {{ $range->to->format('d M Y') }}.</x-empty>
            @endif
        </section>
    @endif

    @if ($shares->sum() > 0)
        <details class="rounded-2xl border border-line bg-surface p-4">
            <summary class="cursor-pointer font-bold">Unpaid invoices by rep · {{ $range->to->format('d M Y') }}</summary>
            <p class="text-muted">All open invoices for these customers through this date, including earlier months. Choose a rep to see their activity.</p>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($shares->sortDesc() as $id=>$amount)
                    @if ($amount > 0)
                        <a class="flex flex-wrap justify-between gap-1 rounded-xl border border-line p-3" href="{{ request()->fullUrlWithQuery(['rep'=>$id,'collector'=>null,'page'=>null]) }}">
                            <span>{{ $repLabel($id) }}</span><b>{{ fmt_rs($amount/100,2) }}</b>
                        </a>
                    @endif
                @endforeach
            </div>
        </details>
    @endif
    <section class="card" id="direct-activity">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="card-title">{{ $collector !== null ? 'Receipts' : 'Account activity' }} · {{ $activity->total() }}</h2>
            <span class="text-muted text-[13px]">Dr means due · Cr means in credit</span>
        </div>
        <p class="m-0 text-muted text-[13px]">Invoice amounts include tax. A rep’s share falls when a receipt is matched. Opening balances, claims, unlinked returns and unmatched payments stay on the account. Collector filters show receipts only.</p>
        @if ($activity->isNotEmpty())
            <div class="table-wrap">
                <table class="data" data-cards="1 2 3 4 5 6 7">
                    <thead><tr>
                        <th>Customer</th><th>Date / reference</th><th>Rep share (Rs)</th><th>Collector</th>
                        <th class="r">Debit</th><th class="r">Credit</th><th class="r">Customer balance</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($activity as $line)
                        @php
                            $isBill = (int) $line->source === 0;
                            $parts = ($isBill ? $sales : $cash)->get($line->entry_id,collect());
                            $unmatched = $line->entry_type === 'payment' ? round(-$line->amount-$parts->sum('paisa')/100,2) : 0;
                        @endphp
                        <tr>
                            <td><a class="font-bold" href="{{ route('ledger.index',$month+$dates+['account'=>'c:'.$line->customer_id]) }}">{{ $line->name }}</a>
                                <small class="block text-muted">{{ $line->area }}</small></td>
                            <td>{{ \Carbon\CarbonImmutable::parse($line->posted)->format('d-m-Y') }}
                                <span class="block text-[13px]">{{ \App\Modules\Ledger\Repositories\LedgerRepository::TYPES[$line->entry_type] }}</span>
                                @if ($isBill && auth()->user()->can('invoices.view'))
                                    <a class="font-bold" href="{{ route('invoices.print',$line->entry_id) }}" target="_blank" rel="noopener">{{ $line->reference }}</a>
                                @else
                                    <b>{{ $isBill ? $line->reference : 'Entry #'.$line->entry_id.' '.$line->reference }}</b>
                                @endif
                                <small class="block text-muted">Created {{ fmt_timestamp($line->created_at) }}</small>
                            </td>
                            <td>
                                @foreach ($parts as $part)
                                    <span @class(['block','font-bold'=> $rep!==null && (int)$rep===(int)$part->rep_id])>{{ $repLabel($part->rep_id) }} · {{ fmt_num($isBill ? $part->amount : $part->paisa/100,2) }}</span>
                                @endforeach
                                @if ($unmatched > 0)<span class="text-warn">Unmatched · {{ fmt_num($unmatched,2) }}</span>
                                @elseif ($parts->isEmpty()) Account only @endif
                            </td>
                            <td>{{ $line->entry_type === 'payment' ? $collectors->get($line->collector_id,'Unknown') : '—' }}</td>
                            <td class="r">{{ $line->amount > 0 ? fmt_num($line->amount,2) : '—' }}</td>
                            <td class="r text-ok">{{ $line->amount < 0 ? fmt_num(-$line->amount,2) : '—' }}</td>
                            <td class="r font-bold">{{ $format($line->balance) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $activity->links() }}
        @else
            <x-empty>No matching direct transactions in this period.</x-empty>
        @endif
    </section>
</x-layouts.app>
