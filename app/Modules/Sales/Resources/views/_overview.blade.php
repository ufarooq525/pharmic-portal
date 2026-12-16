<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="m-0 text-xl font-extrabold">Sales breakdown</h2>
        <p class="m-0 text-sm text-muted">Includes confirmed distributor sales and direct customer sales.</p>
    </div>
    <a href="{{ route('reports.export', ['type' => 'sales'] + $q + $filtered) }}" class="btn btn-sm"><x-icon name="download" :size="16" /> Download sales (CSV)</a>
</div>
<details class="fold sales-filter-panel" @if ($filtered) open @endif>
    <summary>Filter sales by distributor, medical rep or product</summary>
    <form method="get" action="{{ route('workspace.sales') }}" class="toolbar sales-filters" aria-label="Dashboard filters">
        <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
        @foreach ($options as $name => [$all, $list])
            <div class="sales-filter flex min-w-0 flex-col gap-1">
                <label for="d-{{ $name }}" class="label">{{ str($all)->after('All ')->ucfirst()->singular() }}</label>
                <select id="d-{{ $name }}" name="{{ $name }}" class="field min-h-10 py-1.5" data-autosubmit>
                    <option value="">{{ $all }}</option>
                    @foreach ($list as $o)
                        <option value="{{ $o->id }}" @selected($filters[$name] === $o->id)>{{ $o->name }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        @if ($filtered)
            <a href="{{ route('workspace.sales', $q) }}" class="btn min-h-10 justify-self-start">Clear filters</a>
        @endif
        <noscript><button class="btn btn-sm">Apply</button></noscript>
    </form>
</details>

{{-- KPI tiles --}}
<div class="grid grid-cols-2 gap-3.5 md:grid-cols-6 xl:grid-cols-5">
    <x-kpi class="md:col-span-2 xl:col-span-1" icon="box" tone="c1" label="Units sold" :value="fmt_num($t['units'])" :delta="$deltas['units']" :note="'+ '.fmt_num($t['bonus_units']).' bonus units'" />
    <x-kpi class="md:col-span-2 xl:col-span-1" icon="trend" tone="c2" label="Sales value" :value="fmt_rs($t['value_exfp'])" :delta="$deltas['value_exfp']" note="At ex-factory prices" />
    <x-kpi class="md:col-span-2 xl:col-span-1" icon="profit" tone="c6" label="Gross profit" :value="fmt_rs($t['gross_profit'])" :delta="$deltas['gross_profit']" :note="fmt_pct($margin).' of sales'" />
    <x-kpi class="md:col-span-3 xl:col-span-1" icon="receipt" tone="c3" label="Sales tax" :value="fmt_rs($t['sales_tax'])" :note="'Withholding tax '.fmt_num($t['withholding_tax'])" />
    <x-kpi class="col-span-2 md:col-span-3 xl:col-span-1" icon="people" tone="c4" label="Rep incentive" :value="fmt_rs($t['incentive'])" :delta="$deltas['incentive']" note="Based on sales" />
</div>

<div class="dash-grid">
    @if ($noSalesMonth)
        <section class="card span-6" aria-labelledby="nosales-h">
            <x-card-head id="nosales-h" title="Sales this month" icon="trend" tone="c1" />
            <x-empty-state icon="trend" :title="$noSales" :action="$upload[0]" :href="$upload[1]">{{ $noSalesHint }} Sales by distributor and product, top customers and the rep leaderboard fill in here.</x-empty-state>
        </section>
    @else
    {{-- Sales by distributor --}}
        <section class="card span-6" aria-labelledby="dist-h">
            <x-card-head id="dist-h" title="Sales by distributor" icon="truck" tone="c1">At ex-factory prices</x-card-head>
            @if ($byDistributor)
                <ul class="m-0 flex list-none flex-col gap-3.5 p-0">
                    @foreach ($byDistributor as $i => $d)
                        <li class="flex flex-col gap-1.5">
                            <span class="flex items-baseline justify-between gap-3">
                                <span class="flex min-w-0 items-center gap-2"><span class="dot" style="background: {{ $palette[$i % count($palette)] }}"></span><b class="truncate">{{ $d['label'] }}</b></span>
                                <span class="num text-[13px] font-medium">{{ $d['display'] }}</span>
                            </span>
                            <span class="bar-track h-2.5" aria-hidden="true"><span class="block h-full rounded-[7px]" style="width: {{ max(2, round($d['value'] / $distMax * 100)) }}%; background: {{ $palette[$i % count($palette)] }}"></span></span>
                            <span class="text-[12px] text-muted">{{ $d['sub'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <x-empty-state icon="truck" :title="$noSales" :action="$upload[0]" :href="$upload[1]">{{ $noSalesHint }}</x-empty-state>
            @endif
        </section>

    @endif

    @unless ($home)
        <section class="card span-6" aria-labelledby="trend-h">
            <x-card-head id="trend-h" title="Sales over six months" icon="chart" tone="c2">At ex-factory prices</x-card-head>
            @include('sales::_trend')
        </section>
    @endunless

    @unless ($noSalesMonth)
    {{-- Units by product --}}
    <section class="card span-12" aria-labelledby="prod-h">
        <x-card-head id="prod-h" title="Units by product" icon="pill" tone="c3">Sold units, excluding bonus</x-card-head>
        @if ($byProduct)
            <ul class="m-0 grid list-none gap-x-8 gap-y-3.5 p-0 lg:grid-cols-2">
                @foreach ($byProduct as $i => $item)
                    <li class="flex flex-col gap-1.5">
                        <span class="flex items-baseline justify-between gap-3">
                            <span class="flex min-w-0 items-center gap-2"><span class="dot" style="background: {{ $palette[$i % count($palette)] }}"></span><b class="truncate">{{ $item['label'] }}</b></span>
                            <span class="num text-[13px] font-medium">{{ $item['display'] }}</span>
                        </span>
                        <span class="bar-track h-2.5" aria-hidden="true"><span class="block h-full rounded-[7px]" style="width: {{ max(2, round((float) $item['value'] / $productMax * 100)) }}%; background: {{ $palette[$i % count($palette)] }}"></span></span>
                        <span class="text-[12px] text-muted">{{ $item['sub'] }}</span>
                    </li>
                @endforeach
            </ul>
        @else
            <x-empty-state icon="pill" :title="$noSales">{{ $noSalesHint }}</x-empty-state>
        @endif
    </section>

    {{-- Top customers --}}
    <section class="card span-6" aria-labelledby="cust-h">
        <x-card-head id="cust-h" title="Top customers" icon="store" tone="c1">Rs, trade price</x-card-head>
        @if ($topCustomers)
            <ol class="m-0 flex list-none flex-col p-0">
                @foreach ($topCustomers as $i => $c)
                    <li class="flex items-center gap-3 border-b border-hair py-2.5 last:border-0">
                        <span class="rank {{ $i === 0 ? 'bg-accent text-white' : '' }}">{{ $i + 1 }}</span>
                        <span class="flex min-w-0 flex-1 flex-col">
                            <b class="truncate">{{ $c['name'] }}</b>
                            <span class="truncate text-[12px] text-muted">{{ $c['area'] ?: 'No area' }} · {{ str($c['distributor'])->before(' ') }} · {{ fmt_num($c['units']) }} units</span>
                        </span>
                        <span class="num text-right font-medium">{{ fmt_num($c['value']) }}</span>
                    </li>
                @endforeach
            </ol>
        @else
            <x-empty-state icon="store" title="No customer sales yet">The biggest buyers of the month show here.</x-empty-state>
        @endif
    </section>

    {{-- Reps --}}
    <section class="card span-6" aria-labelledby="rep-h">
        <x-card-head id="rep-h" title="Medical rep leaderboard" icon="award" tone="c4" />
        @if ($byRep['rows'])
            @php($repMax = max(1, ...array_column($byRep['rows'], 'value')))
            <ul class="m-0 flex list-none flex-col gap-3 p-0">
                @foreach ($byRep['rows'] as $i => $r)
                    <li class="flex items-center gap-3">
                        <span class="flex size-10 flex-none items-center justify-center rounded-full text-[13px] font-extrabold text-white" style="background: {{ $palette[$i % count($palette)] }}" aria-hidden="true">{{ $initials($r['name']) }}</span>
                        <span class="flex min-w-0 flex-1 flex-col gap-1">
                            <span class="flex items-baseline justify-between gap-2"><b class="truncate">{{ $r['name'] }}</b><span class="num text-[13px]">{{ fmt_num($r['value']) }}</span></span>
                            <span class="bar-track h-2" aria-hidden="true"><span class="bar-fill" style="width: {{ max(2, round($r['value'] / $repMax * 100)) }}%"></span></span>
                            <span class="text-[12px] text-muted">{{ $r['territory'] }} · incentive {{ fmt_rs($r['incentive']) }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @else
            <x-empty-state icon="award" title="No rep sales yet">Reps rank here once their customers’ sales are confirmed.</x-empty-state>
        @endif
        @if ($byRep['waiting'] > 0)
            <p class="m-0 rounded-[12px] bg-warn-soft px-3 py-2 text-[13px] text-warn">{{ fmt_rs($byRep['waiting']) }} incentive is waiting on customers with no rep. @can('customers.assign')<a href="{{ route('customers.index', $q + ['status' => 'needs_rep']) }}" class="font-bold text-warn">Assign reps</a>@endcan</p>
        @endif
    </section>

    @endunless

    {{-- Stock --}}
    <section class="card span-12" aria-labelledby="stock-h">
        <x-card-head id="stock-h" title="Stock watch" icon="warehouse" tone="c5">
            @can('stock.view')
            <a href="{{ route('inventory.index', $q) }}" class="inline-flex items-center gap-1 font-bold text-accent-text no-underline hover:underline">Inventory <x-icon name="arrow" :size="14" /></a>
            @endcan
        </x-card-head>
        @if ($stock)
            <ul class="m-0 grid list-none gap-x-8 gap-y-3.5 p-0 lg:grid-cols-2">
                @foreach (array_slice($stock, 0, 6) as $s)
                    @php([$lvl, $tone] = $levels[$s['level']])
                    <li class="flex items-center gap-3">
                        <span class="flex min-w-0 flex-1 flex-col gap-1">
                            <span class="flex items-baseline justify-between gap-2"><b class="truncate">{{ $s['name'] }}</b><span class="num whitespace-nowrap text-[13px] text-muted">{{ fmt_num($s['closing']) }} units</span></span>
                            <span class="bar-track h-2" aria-hidden="true"><span class="block h-full rounded-[7px] bg-{{ $tone }}" style="width: {{ $s['cover'] === null ? 100 : max(3, min(100, round($s['cover'] / 6 * 100))) }}%"></span></span>
                        </span>
                        <span class="w-14 flex-none text-right text-[12px] text-muted max-sm:hidden">{{ $s['cover'] !== null ? fmt_num($s['cover'], 1).' mo' : '–' }}</span>
                        <x-chip :tone="$tone">{{ $lvl }}</x-chip>
                    </li>
                @endforeach
            </ul>
            <p class="m-0 text-[12px] text-muted">The six products with the least stock left. The bar shows months of cover, full at six months.</p>
        @else
            <x-empty-state icon="warehouse" title="No stock recorded yet" :action="$user->can('stock.view') ? 'Inventory' : null" :href="route('inventory.index', $q)">Post a stock receipt to start tracking cover.</x-empty-state>
        @endif
    </section>
</div>
