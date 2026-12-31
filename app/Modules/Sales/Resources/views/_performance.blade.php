@php
    $params=['period'=>$period->format('Y-m'),'range'=>$range->preset];
    if (!$personal && request()->boolean('whole_files')) $params['whole_files']=1;
    $route=$personal ? 'my.index' : 'reports.performance';
    $start=\Carbon\CarbonImmutable::parse(config('pharmic.go_live'));
    $missing=$coverage->sum(fn($d)=>$d['missing']->count());
    $name=$personal ? 'My sales' : $roster->get($rep,'All medical reps');
    $sections=[];
    if (!$rep) $sections['Medical reps']=$team;
    $sections['Products']=$products;
    if ($range->preset!=='month') $sections['Months with sales']=$months;
    $followUp = $rep && request()->boolean('follow_up');
    if ($rep) {
        $customerRows = $followUp
            ? $customers->where('current', true)->where('bought', 0)
            : $customers;
        $sections[$personal?'My customers':'Customers'] = $customerRows;
    }
    if ($review->isNotEmpty()) $sections['Unassigned · excluded from rep totals']=$review;
@endphp
<section class="card rep-sheet flex flex-col gap-4">
    @if (isset($params['whole_files']) && !$range->to->isLastOfMonth())
        <p class="text-muted">Partial month · {{ $range->to->format('F') }} distributor files excluded. Direct invoices run through {{ $range->to->format('j M Y') }}.</p>
    @endif
    <div class="rep-toolbar">
        <nav class="tabs no-print" aria-label="Performance dates">
            @foreach (['month'=>'Month','ytd'=>'Calendar YTD','fytd'=>'Financial YTD'] as $key=>$label)
                <a href="{{ route($route,['range'=>$key,'rep'=>$personal?null:$rep]+$params) }}" class="tab" @if ($range->preset===$key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @unless ($personal)
            <form method="get" action="{{ route($route) }}" class="no-print">
                @foreach ($params as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <label class="sr-only" for="performance-rep">Medical rep</label>
                <select id="performance-rep" class="field" name="rep" data-autosubmit>
                    <option value="">All medical reps</option>
                    @foreach ($roster as $id=>$label)<option value="{{ $id }}" @selected($rep===$id)>{{ $label }}</option>@endforeach
                </select>
                <noscript><button class="btn">Show</button></noscript>
            </form>
        @endunless
    </div>
    <div>
        <h2 class="card-title">{{ $name }} · {{ $range->from->format('d-m-Y') }} – {{ $range->to->format('d-m-Y') }}</h2>
        @if ($range->from->lt($start))<p class="mt-1 mb-0 text-sm text-warn">Partial history · Records before {{ $start->format('d-m-Y') }} may be incomplete.</p>@endif
    </div>
    <div class="profit-summary rep-summary">
        <div class="profit-result"><span>Net sales at TP</span><b>{{ fmt_rs($totals['net'],2) }}</b></div>
        <div><span>Direct customers</span><b>{{ fmt_rs($totals['direct'],2) }}</b></div>
        <div><span>Distributor customers</span><b>{{ fmt_rs($totals['reported'],2) }}</b></div>
        <div><span>Assigned now</span><b>{{ $totals['assigned'] }}</b></div>
        <div><span>Buying customers</span><b>{{ $totals['bought'] }}</b></div>
    </div>
    <div class="rep-figures">
        <span>Gross TP <b>{{ fmt_rs($totals['gross'],2) }}</b></span>
        <span>Discount <b>{{ fmt_rs($totals['discount'],2) }}</b></span>
        <span>Units <b>{{ fmt_num($totals['units'],(int)$totals['units']==$totals['units']?0:2) }}</b></span>
        <span>Bonus <b>{{ fmt_num($totals['bonus'],(int)$totals['bonus']==$totals['bonus']?0:2) }}</b></span>
        <span>Eligible Ex-FP <b>{{ fmt_rs($totals['eligible'],2) }}</b></span>
        @if ($preview)<span>Pack preview <b>{{ fmt_rs($totals['preview'],2) }}</b></span>@endif
        @if ($totals['outstanding']!==null)<span>Direct outstanding <b>{{ fmt_rs($totals['outstanding'],2) }}</b></span>@endif
    </div>
    @if ($sources->isNotEmpty())
        <details class="rounded-xl border border-line px-4 py-3" @if (request()->boolean('print')) open @endif>
            <summary class="cursor-pointer font-bold">Discounts by source</summary>
            @foreach ($sources as $source)
                <div class="rep-figures mt-3">
                    <strong>{{ $source['name']==='Direct'?'Direct invoices':'Confirmed files' }}</strong>
                    @foreach (['gross'=>'Gross TP','discount'=>'Discount','net'=>'Net TP','exfp'=>'Sales Ex-FP'] as $field=>$title)
                        <span>{{ $title }} <b>{{ fmt_rs($source[$field],2) }}</b></span>
                    @endforeach
                </div>
            @endforeach
        </details>
    @endif
    @if ($coverage->isNotEmpty())
        <details class="rep-coverage rounded-xl px-4 py-3 {{ $missing?'bg-warn-soft text-warn':'bg-sunk' }}" @if(request()->boolean('print')) open @endif>
            <summary class="cursor-pointer font-bold">{{ $missing ? $missing.' monthly '.str('file')->plural($missing).' awaiting confirmation' : 'All monthly files confirmed' }} · File coverage</summary>
            @foreach ($coverage as $file)
                <div class="mt-2 text-sm"><b>{{ $file['name'] }}</b> · Last confirmed {{ $file['last'] }} @if($file['missing']->isNotEmpty()) · Missing {{ $file['missing']->join(', ') }} @endif</div>
            @endforeach
        </details>
    @endif
    @if ($preview && !$personal && !$rep && $range->preset === 'month' && $range->to->isLastOfMonth())
        <a class="btn btn-sm no-print" href="{{ route('payroll.distributor',['period'=>$period->format('Y-m'),'review'=>1]) }}">Review held distributor sales</a>
    @endif
    @if ($review->isNotEmpty())
        <a class="text-sm font-bold text-warn" href="#rep-review">{{ fmt_rs($review->sum('net'),2) }} unassigned · Review excluded sales ↓</a>
    @endif
    @if ($credit = $credit ?? null)
        {{-- Files confirmed before their customers had a rep keep "no rep"; credit them to today's reps. --}}
        <div class="no-print flex flex-wrap items-center gap-3 rounded-xl bg-sunk px-4 py-3 text-sm">
            <span class="mr-auto">{{ fmt_num($credit['lines']) }} file {{ str('line')->plural($credit['lines']) }} in {{ $credit['month']->format('F Y') }} {{ $credit['lines'] === 1 ? 'was' : 'were' }} confirmed before {{ $credit['lines'] === 1 ? 'its customer' : 'their customers' }} had a rep.</span>
            @if ($credit['closed'])
                <span class="text-muted">Reopen {{ $credit['month']->format('F Y') }} on the Closing checklist to credit them to current reps.</span>
            @else
                <form method="post" action="{{ route('imports.credit-reps') }}">
                    @csrf
                    <input type="hidden" name="period" value="{{ $credit['month']->format('Y-m') }}">
                    <button class="btn btn-primary btn-sm">Credit to current reps</button>
                </form>
            @endif
            <small class="w-full text-muted">Each line goes to the rep its customer has now (product rep first). Lines already credited to a rep, and amounts, bonus and stock, stay the same. Customers with no rep stay unassigned.</small>
        </div>
    @endif
    <div class="text-sm text-muted">
        Direct sales use invoice discounts. Confirmed customer files include a 10% discount. Shipments to distributors are excluded.
        Customers with positive net units count once in each total.
        @if ($totals['held'])<b>{{ $totals['held'] }} credited {{ str('line')->plural($totals['held']) }} held for review.</b>@endif
        @if ($preview) {{ \App\Modules\Payroll\Support\IncentiveBasis::perPack($range->from) ? 'Payroll adds these per-pack amounts to the incentive %.' : (\App\Modules\Payroll\Support\IncentiveBasis::perPack($range->to) ? 'Payroll adds per-pack amounts to the incentive % from '.\App\Modules\Payroll\Support\IncentiveBasis::packsFrom()->format('F Y').'.' : 'Pack previews do not change payroll.') }} @if($totals['estimated']) {{ $totals['estimated'] }} lines use estimated rates. @endif @endif
        @if ($totals['outstanding']!==null) Direct outstanding includes earlier unpaid invoice shares through {{ $range->to->format('d-m-Y') }}. @endif
    </div>
</section>
@if ($targets)
    <section class="card flex flex-col gap-3" id="rep-targets" aria-labelledby="rep-targets-h">
        <h2 id="rep-targets-h" class="card-title">Monthly targets · {{ $name }}</h2>
        @if ($targets['rows']->isEmpty())
            <x-empty>No product has a rep target in these dates. Set one under Products &amp; prices.</x-empty>
        @else
            <div class="table-wrap">
                <table class="data" data-cards="1 4 last">
                    <thead><tr>
                        <th scope="col">Product</th><th scope="col" class="r">Target / month</th><th scope="col" class="r">Boxes counted</th>
                        <th scope="col" class="r">{{ $targets['months'] > 1 ? 'Months reached' : 'Reached' }}</th><th scope="col" class="r">Target bonus (Rs)</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($targets['rows'] as $t)
                        <tr>
                            <td class="font-bold">{{ $t['name'] }}</td>
                            <td class="r">{{ fmt_num($t['target_packs']) }} boxes · {{ fmt_rs($t['target_amount'],2) }}</td>
                            <td class="r">{{ fmt_num($t['packs'], (int) $t['packs'] == $t['packs'] ? 0 : 2) }}</td>
                            <td class="r">
                                @if ($targets['months'] > 1)
                                    {{ $t['reached'] }} of {{ $t['months'] }}
                                @else
                                    <x-chip :tone="$t['reached'] ? 'ok' : 'warn'">{{ $t['reached'] ? 'Reached' : fmt_num(max(0, $t['target_packs'] - $t['packs'])).' to go' }}</x-chip>
                                @endif
                            </td>
                            <td class="r font-bold">{{ fmt_num($t['earned'],2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><td>Target bonus total</td><td></td><td class="r">{{ fmt_num($targets['rows']->sum('packs')) }}</td><td></td><td class="r">{{ fmt_num($targets['earned'],2) }}</td></tr></tfoot>
                </table>
            </div>
        @endif
        <p class="m-0 text-[13px] text-muted">
            Each month, a product’s target is met when the boxes counted reach it, and its amount is earned once for that month.
            Boxes counted are the same as for the pack incentive: direct and distributor customer sales credited to this rep, less returns, without bonus boxes or held lines.
            @if ($targets['in_progress']) The month is not over, so these can still change. @endif
            Targets do not change payroll yet.
        </p>
    </section>
@endif
@foreach ($sections as $heading=>$items)
    @php
        $isTeam=$items===$team;
        $isReview=$items===$review;
        $isCustomers=$rep && $items===$customerRows;
        $pageName=$isCustomers ? 'customers' : 'group'.$loop->index;
        $list=\App\Support\Paginate::collection($items->map(fn($item,$key)=>$item+['key'=>$key]),25,$pageName,'rep-'.$pageName);
    @endphp
    <section class="card rep-breakdown" id="{{ $isReview?'rep-review':'rep-'.$pageName }}">
        <h2 class="card-title mb-3">{{ $heading }} · {{ $items->count() }}</h2>
        @if ($isCustomers)
            <nav class="mb-3 flex flex-wrap gap-2 no-print" aria-label="Customer follow-up">
                <a class="btn btn-sm" @if (!$followUp) aria-current="page" @endif href="{{ route($route, ['rep'=>$personal?null:$rep]+$params) }}#rep-{{ $pageName }}">All customers</a>
                <a class="btn btn-sm" @if ($followUp) aria-current="page" @endif href="{{ route($route, ['rep'=>$personal?null:$rep,'follow_up'=>1]+$params) }}#rep-{{ $pageName }}">No credited purchases ({{ $totals['without_purchase'] }})</a>
            </nav>
            @if ($followUp)
                <p class="mb-3 text-sm text-muted">Only this list is filtered. These customers are assigned now and have no positive net units credited to this rep in the selected period. Check missing files and unassigned sales before following up.</p>
            @endif
        @endif
        @if ($list->isEmpty())
            <x-empty>{{ $isCustomers?($followUp?'No assigned customers need follow-up.':'No customers linked yet.'):'No credited sales in this period.' }}</x-empty>
        @else
            <div class="profit-list">
                <div class="profit-grid profit-head" aria-hidden="true">
                    <span>{{ $isTeam?'Medical rep':($isReview?'Reason':'Name') }}</span><span>Units</span><span>Direct TP</span><span>File TP</span><span>Net TP</span><span>Eligible Ex-FP</span><span>{{ $isCustomers?'Bonus':'Bought' }}</span>
                </div>
                @foreach ($list as $line)
                    <details class="profit-row">
                        <summary class="profit-grid">
                            <span>
                                @if ($isCustomers)
                                    <b data-source-name="{{ $line['name'] }}">{{ imported_name($line['name']) }}</b>
                                    <small>{{ $line['distributor'] }} · {{ $line['area'] }}</small>
                                @elseif ($isTeam)
                                    <a class="font-bold text-accent underline" href="{{ route($route,['rep'=>$line['key']]+$params) }}">{{ $line['name'] }}</a>
                                    <small>{{ $line['assigned'] }} assigned now</small>
                                    @if ($line['without_purchase'])
                                        <a class="block py-2 text-sm font-bold text-accent underline" href="{{ route($route, ['rep'=>$line['key'],'follow_up'=>1]+$params) }}#rep-customers">{{ $line['without_purchase'] }} without credited purchases</a>
                                    @endif
                                @else
                                    <b>{{ $line['name'] }}</b>
                                @endif
                                @if ($line['held'] && !$isReview)<small class="text-warn">{{ $line['held'] }} held</small>@endif
                            </span>
                            <span><small>Units</small>{{ fmt_num($line['units'],2) }}</span>
                            @foreach (['direct'=>'Direct TP','reported'=>'File TP','net'=>'Net TP','eligible'=>'Eligible Ex-FP'] as $key=>$label)
                                <span @class(['font-bold'=>$key==='net'])><small>{{ $label }}</small>{{ fmt_num($line[$key],2) }}</span>
                            @endforeach
                            <span><small>{{ $isCustomers?'Bonus':'Bought' }}</small>{{ $isCustomers?fmt_num($line['bonus'],2):$line['bought'] }}</span>
                        </summary>
                        <div class="profit-detail">
                            <dl class="profit-values">
                                @foreach (['gross'=>'Gross TP','discount'=>'Discount','bonus'=>'Bonus units','exfp'=>'Sales Ex-FP','preview'=>'Pack preview','outstanding'=>'Direct outstanding'] as $key=>$label)
                                    @if (isset($line[$key]))<div><dt>{{ $label }}</dt><dd>{{ fmt_num($line[$key],2) }}</dd></div>@endif
                                @endforeach
                            </dl>
                        </div>
                    </details>
                @endforeach
            </div>
            {{ $list->links() }}
        @endif
    </section>
@endforeach
