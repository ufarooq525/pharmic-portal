@php
    $group=$filters['group'];
    $channel=$filters['channel'];
    $groups=['product'=>'Products','account'=>'Accounts','rep'=>'Medical reps','month'=>'Months','items'=>'Lines'];
    $sources=[''=>'Sales (direct + files)'] + \App\Modules\Sales\Repositories\ProfitRepository::CHANNELS;
    $show = fn ($value) => is_null($value) ? '—' : fmt_num($value,2);
    $margin = fn ($value) => is_null($value) ? '—' : fmt_pct($value,2);
    $change = fn ($params) => request()->fullUrlWithQuery($params+['range'=>$range->preset,'page'=>null,'print'=>null]);
    $drill = function ($row) use ($group,$change,$range) {
        $params=['group'=>'items'];
        if ($group==='month') {
            $month=\Carbon\CarbonImmutable::parse($row['month_key'].'-01');
            $params+=['range'=>'custom','from'=>$range->from->max($month)->toDateString(),'to'=>$range->to->min($month->endOfMonth())->toDateString()];
        } elseif ($group==='account') {
            $params+=['account'=>$row['is_direct'] ? 'c:'.$row['customer_id'] : 'd:'.$row['distributor_id']];
        } elseif ($group==='rep') {
            $params+=['rep'=>$row['rep_id'] ?? 0];
        } else {
            $params+=['product'=>$row['product_id']];
        }
        return $change($params);
    };
@endphp
<nav class="tabs flex-wrap self-start no-print" aria-label="Sales channel">
    @foreach ($sources as $key=>$label)
        @php
            $params=['channel'=>$key ?: null];
            if ($key && $key !== $channel) {
                $prefix=$key==='direct' ? 'c:' : 'd:';
                if (!str_starts_with((string)$filters['account'],$prefix)) {
                    $params+=['account'=>null,'distributor'=>null];
                }
                if ($group==='product' && !$filters['product']) $params['group']='account';
            }
        @endphp
        <a class="tab" href="{{ $change($params) }}" @if ((string)$channel===$key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
<div class="hidden print:block">
    <b>{{ $sources[$channel ?? ''] }} · {{ $groups[$group] }}</b>
    @foreach ($filterOptions as $key=>[$label,$options])
        @if (filled($filters[$key])) · {{ $label }} {{ collect($options)->firstWhere('id',$filters[$key])?->name }} @endif
    @endforeach
</div>
@if ($totals['flagged'])
    <div role="note" class="rounded-xl bg-warn-soft px-4 py-3 text-warn">
        <b>{{ $totals['flagged'] }} {{ str('line')->plural($totals['flagged']) }} with missing cost or Ex-FP.</b>
        Sales are included. Profit and margin are blank where the cost is missing.
        @if ($group !== 'items')<a class="font-bold underline no-print" href="{{ $change(['group'=>'items']) }}">Check invoice lines</a>@endif
    </div>
@endif
@if ($rows->isNotEmpty())
    <div class="profit-summary">
        <div><span>Net trade value (DP)</span><b>{{ fmt_rs($totals['value_tp'],2) }}</b></div>
        <div><span>Billed cost</span><b>{{ fmt_rs($totals['cost'],2) }}</b></div>
        <div><span>Ex-FP value</span><b>{{ fmt_rs($totals['value_exfp'],2) }}</b></div>
        <div class="profit-result"><span>Gross profit (net TP − cost)</span><b>{{ $totals['profit'] === null ? 'Needs review' : fmt_rs($totals['profit'],2) }}</b></div>
        <div><span>Gross margin</span><b>{{ $margin($totals['margin']) }}</b></div>
    </div>
    <div class="profit-channels">
        @foreach ($channels as $key=>$part)
            <div>
                <b>{{ $sources[$key] }}@if ($key === 'distributor' && ! $channel) <small class="font-normal text-muted">not in sales total</small>@endif</b>
                <span>Net TP <strong>{{ fmt_rs($part['value_tp'],2) }}</strong></span>
                <span>Profit <strong>{{ is_null($part['profit']) ? 'Needs review' : fmt_rs($part['profit'],2) }}</strong></span>
                <span>Margin <strong>{{ $margin($part['margin']) }}</strong></span>
            </div>
        @endforeach
    </div>
    <details class="profit-bridge rounded-xl border border-line px-4 py-3" @if (request()->boolean('print')) open @endif>
        <summary class="cursor-pointer font-bold">Prices, discounts and taxes · Billed {{ fmt_rs($totals['billed'],2) }}</summary>
        @foreach ($channels as $key=>$part)
            <h3 class="mb-0 mt-3 text-sm">{{ $sources[$key] }}</h3>
            @include('sales::_profit-values',['values'=>$part])
        @endforeach
        <h3 class="mb-0 mt-3 text-sm">{{ $channel ? 'Total' : 'Sales total (direct + files)' }}</h3>
        @include('sales::_profit-values',['values'=>$totals])
    </details>
@endif
<div class="flex flex-wrap items-center justify-between gap-2">
    <nav class="tabs flex-wrap no-print" aria-label="Group profit by">
        @foreach ($groups as $key=>$label)
            <a class="tab" href="{{ $change(['group'=>$key]) }}" @if ($group===$key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if ($rows->total())<span class="text-sm text-muted">{{ $rows->total() }} {{ str('row')->plural($rows->total()) }} · Amounts in Rs</span>@endif
</div>
@if ($rows->isNotEmpty())
    <div class="profit-list">
        <div class="profit-grid profit-head" aria-hidden="true">
            <span>{{ $columns['name'][0] }}</span><span>Units</span><span>Net trade (DP)</span><span>Cost</span><span>Ex-FP</span><span>Gross profit</span><span>Margin</span>
        </div>
        @foreach ($rows as $row)
            <details class="profit-row">
                <summary class="profit-grid">
                    <span>
                        <b>{{ $row['name'] }}</b>
                        @if ($group==='items')
                            <small>{{ $row['date'] }} · {{ $row['customer'] }} · {{ $row['product'] }}</small>
                        @elseif ($group==='account')
                            <small>{{ $row['channel'] }} · {{ $row['area'] }}</small>
                        @endif
                        @if ($row['flagged'])<small class="text-warn">{{ $row['review'] }}</small>@endif
                    </span>
                    <span><small>Units</small>{{ fmt_num($row['units']) }}</span>
                    @foreach (['value_tp'=>'Net trade (DP)','cost'=>'Cost','value_exfp'=>'Ex-FP','profit'=>'Gross profit'] as $key=>$label)
                        <span @class(['font-bold'=>$key==='profit','text-bad'=>$row[$key]<0])><small>{{ $label }}</small>{{ $show($row[$key]) }}</span>
                    @endforeach
                    <span><small>Margin</small>{{ $margin($row['margin']) }}</span>
                </summary>
                <div class="profit-detail">
                    @include('sales::_profit-values',['values'=>$row])
                    @if ($group==='items')
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-muted">{{ $row['created'] ? 'Created '.$row['created'].' · ' : '' }}{{ $row['channel'] }}</span>
                            @if ($row['invoice_id'])@can('invoices.view')<a class="btn btn-sm" target="_blank" rel="noopener" href="{{ route('invoices.print',$row['invoice_id']) }}">Open invoice</a>@endcan @endif
                        </div>
                    @else
                        <a class="btn btn-sm mt-3" href="{{ $drill($row) }}">View lines →</a>
                    @endif
                </div>
            </details>
        @endforeach
    </div>
    {{ $rows->links() }}
@else
    <x-empty>No company invoices match these dates and filters.</x-empty>
    <a class="btn self-start" href="{{ route('reports.show',['type'=>'profit','period'=>$period->format('Y-m'),'range'=>'month']) }}">Clear filters</a>
@endif
<p class="m-0 text-[13px] text-muted">Gross profit uses billed units at saved Ex-FP less billed cost. Margin uses total Ex-FP. Trade discounts, bonus costs, taxes, incentives and overheads do not reduce this measure. Distributor resale files are excluded.</p>
