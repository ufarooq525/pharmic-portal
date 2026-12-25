@php
    $uses = $report->uses();
    $source = match ($type) {
        'aging' => 'from the ledger: invoices, returns, credit notes, payments and claims',
        'stock' => 'from stock received, invoiced, returned and transferred out',
        'customers' => 'from confirmed distributor customer-wise files, for checking only',
        default => 'from issued invoices, less returns and credit notes',
    };
    // The "for whom" filters this report uses, in one order everywhere.
    $filterOptions = array_intersect_key(['account' => ['Customer', $customers], 'product' => ['Product', $products], 'rep' => ['Medical rep', $reps]], array_flip($uses));
    $keepRange = ['range' => $range->preset] + $range->query() + ['period' => $period->format('Y-m')];
    $profit = $type==='profit';
    $goLive=\Carbon\CarbonImmutable::parse(config('pharmic.go_live'));
    if ($profit) {
        $filterOptions['account'][0] = match ($filters['channel']) {
            'distributor' => 'Distributor',
            'direct' => 'Direct customer',
            default => 'Distributor or customer',
        };
        if ($filters['channel']) {
            $prefix = $filters['channel'] === 'direct' ? 'c:' : 'd:';
            $filterOptions['account'][1] = $customers->filter(fn ($account) => str_starts_with($account->id, $prefix) || $account->id === $filters['account']);
        }
        $filterOptions['rep'][1] = $reps->toBase()->prepend((object) ['id' => 0, 'name' => 'No medical rep']);
        $keepRange+=['group'=>$filters['group'],'channel'=>$filters['channel']];
    }
    $notes = [
        'summary' => 'Sales total = direct customers’ invoices + the distributors’ customer-wise files less 10%. The table is every document in these dates: invoices, return invoices and credit notes, with the Net line, including invoices to distributors (shipments, not sales). Transfers out are left out. Payments and claims received are for the chosen customer, in the same dates.',
        'accounts' => 'Each distributor and each direct customer, biggest first. Share is their part of sales at trade price in these dates.',
        'incentive' => 'Incentive is Ex-FP value × the product’s incentive % on the invoice date, credited to the medical rep chosen on each invoice. Returns and credit notes take it back. Bonus earns no incentive.',
        'months' => 'One line per month, by invoice date.',
        'invoices' => 'Every invoice, return invoice and credit note in these dates, oldest first. With a product chosen, only that product’s lines are counted.',
        'bonus' => 'Bonus units given on each invoice, valued at cost and at Ex-FP. Bonus taken back on a return invoice or credit note shows as negative.',
        'taxes' => 'Sales tax and withholding tax charged: the trade-price value at the product’s rates on the invoice date. Returns and credit notes take them back.',
        'aging' => 'Money in (payments, claims, returns, credit notes) pays off the oldest first: the opening balance, then the oldest invoices. What is still owed is aged from each invoice’s date. Same balance as the Ledger.',
        'stock' => 'Invoiced out includes bonus units. Corrections are changes made on the Inventory page.',
        'customers' => 'What each distributor reported selling to its customers, with each customer’s medical rep. These sales are not company invoices: they never change stock, the ledger or incentive.',
    ];
@endphp
<x-layouts.app :title="$report->label()" description="{{ $report->label() }}, {{ $range->label() }}, {{ $source }}.">
    <x-page-header title="Reports" sub="Choose a report and a date range. Amounts in rupees.">
        <x-print-export :export="route('reports.export', ['type' => $type] + request()->query())" />
    </x-page-header>

    {{-- What: the reports, in two groups --}}
    <nav class="flex flex-col gap-2 no-print" aria-label="Reports">
        @foreach ($groups as $group => $types)
            @if (count($types))
                <div class="flex flex-wrap items-center gap-2">
                    <span class="w-14 text-[13px] font-bold text-muted">{{ $group }}</span>
                    <div class="tabs flex-wrap">
                        @foreach ($types as $t)
                            <a href="{{ route('reports.show', ['type' => $t->value] + request()->except(['page','channel','group','print'])) }}" class="tab" @if ($type === $t->value) aria-current="page" @endif>{{ $t->tab() }}</a>
                        @endforeach
                        @if ($group === 'Sales')
                            <a class="tab" href="{{ route('reports.performance',['period'=>$period->format('Y-m'),'range'=>in_array($range->preset,['ytd','fytd'])?$range->preset:'month','rep'=>$filters['rep']??null]) }}">Rep performance</a>
                            @if(auth()->user()->visibleDistributorIds() === null && auth()->user()->can('payroll.view') && auth()->user()->can('imports.view') && auth()->user()->can('invoices.view'))
                                <a class="tab" href="{{ route('payroll.distributor',['period'=>$period->format('Y-m')]) }}">Distributor sales</a>
                            @endif
                        @endif
                    </div>
                </div>
            @endif
        @endforeach
    </nav>

    <section @class(['card flex flex-col gap-4','profit-sheet'=>$profit]) aria-labelledby="rep-h">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="rep-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c2)"><x-icon name="chart" /></span>{{ $report->label() }}</h2>
            <div class="report-filters">
                {{-- When: one choice, applied at once; Custom adds From and To --}}
                <form method="get" action="{{ route('reports.show', ['type' => $type]) }}" class="report-dates" aria-label="Report dates" data-period-form>
                    <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                    @foreach (array_filter($filters, fn ($v, $k) => $k !== 'scope' && filled($v), ARRAY_FILTER_USE_BOTH) as $k => $v)
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endforeach
                    <div class="flex flex-col gap-1">
                        <label for="rp-range" class="label">{{ $type === 'aging' ? 'Owed on the last day of' : 'Dates' }}</label>
                        <select id="rp-range" name="range" class="field min-h-10 py-1.5" data-period-choice>
                            @foreach ($presets as $key => $label)
                                <option value="{{ $key }}" @selected($range->preset === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex flex-wrap items-end gap-2" data-period-custom @unless ($range->preset === 'custom') hidden @endunless>
                        <div class="flex flex-col gap-1">
                            <label for="rp-from" class="label">From</label>
                            <input id="rp-from" type="date" name="from" value="{{ $range->from->toDateString() }}" class="field min-h-10 w-auto py-1.5" @unless ($range->preset === 'custom') disabled @endunless>
                        </div>
                        <div class="flex flex-col gap-1">
                            <label for="rp-to" class="label">To</label>
                            <input id="rp-to" type="date" name="to" value="{{ $range->to->toDateString() }}" class="field min-h-10 w-auto py-1.5" @unless ($range->preset === 'custom') disabled @endunless>
                        </div>
                    </div>
                    <noscript><button class="btn btn-sm">Show</button></noscript>
                </form>
                {{-- Keep the product and customer fields in their usual slots across reports. --}}
                <x-filter-bar :filters="$filters" :keep="$keepRange" :options="$filterOptions" />
            </div>
        </div>

        @if ($profit || in_array($range->preset, ['ytd','fytd'], true))
            <p class="m-0 text-sm text-muted">{{ $range->from->format('d-m-Y') }} – {{ $range->to->format('d-m-Y') }} · {{ $profit ? 'Company invoices less returns and credit notes' : $source }}.</p>
            @if ($range->from->lt($goLive))
                <p class="m-0 rounded-xl bg-warn-soft p-3 text-sm text-warn" role="note">Partial history · The portal went live on {{ $goLive->format('d-m-Y') }}. Earlier figures may be incomplete.</p>
            @endif
        @else
            <p class="text-sm text-muted">{{ $range->label() }}, {{ $source }}.</p>
        @endif

        @if (! empty($kpis))
            <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3.5">
                @foreach ($kpis as $label => [$value, $kpiNote])
                    <x-kpi :label="$label" :value="$value === null ? '–' : fmt_rs($value, 2)" :note="$kpiNote" />
                @endforeach
            </div>
        @endif

        @if ($profit)
            @include('sales::_profit')
        @else
        @if ($type === 'summary' && $channels)
            <div class="flex flex-wrap items-center gap-x-5 gap-y-2 rounded-xl border border-line px-4 py-3">
                <b>Net TP by channel</b>
                @foreach ($channels as $channel=>$amounts)
                    <span>{{ \App\Modules\Sales\Repositories\ProfitRepository::CHANNELS[$channel] ?? $channel }}{{ $channel === 'distributor' ? ' (not in sales total)' : '' }} · <b>{{ fmt_rs($amounts['value_tp'],2) }}</b></span>
                @endforeach
                <a class="font-bold no-print" href="{{ route('reports.show',['type'=>'profit'] + request()->except(['page','print','group','channel'])) }}">View profit →</a>
            </div>
        @endif
        @include('sales::_report-table', ['empty' => match ($type) {
            'aging' => 'Nobody owes anything on that day.',
            'stock' => 'No stock movements in these dates.',
            'customers' => 'No confirmed distributor files match these choices for '.$range->label().'.',
            default => 'No invoices match these choices for '.$range->label().'.',
        }])

        @endif
        @if (! empty($note))<p class="m-0 text-[13px] font-semibold">{{ $note }}</p>@endif
        @isset($notes[$type])<p class="m-0 text-[13px] text-muted">{{ $notes[$type] }}</p>@endisset
        @if ($type === 'incentive')
            <p class="m-0 text-[13px] text-muted no-print">Distributor customer sales are not in this report. See each rep’s sales from the distributor files on
                <a href="{{ route('reports.performance',['period'=>$period->format('Y-m'),'range'=>in_array($range->preset,['ytd','fytd'])?$range->preset:'month','rep'=>$filters['rep']??null]) }}">Rep performance</a>@can('imports.view'), or customer by customer on <a href="{{ route('reports.show', ['type' => 'customers'] + request()->except(['page','channel','group','print'])) }}">Customer-wise</a>@endcan.</p>
        @endif
    </section>
</x-layouts.app>
