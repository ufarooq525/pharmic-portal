@php
    $month=['period'=>$period->format('Y-m')];
    $query=$month+$filters;
@endphp
<x-layouts.app title="Distributor sales">
    <x-page-header title="Distributor sales" :sub="$period->format('F Y').' · Confirmed customer files only. Company inventory and payslips stay unchanged.'">
        <x-print-export :export="route('payroll.distributor',$query+['export'=>1])"/>
    </x-page-header>
    <nav class="tabs no-print" aria-label="Pay calculation">
        <a class="tab" href="{{ route('payroll.index',$month) }}">Payroll</a>
        <a class="tab" href="{{ route('payroll.packs',$month) }}">Per-pack preview</a>
        <a class="tab" href="{{ route('payroll.salesmen', $month) }}">Salesmen</a>
        <a class="tab" aria-current="page" href="{{ route('payroll.distributor',$month) }}">Distributor sales</a>
    </nav>
    <form class="card grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 no-print" action="{{ route('payroll.distributor') }}" method="get">
        <input type="hidden" name="period" value="{{ $month['period'] }}">
        @foreach($options as $key=>[$label,$choices])
            <label class="grid gap-1 min-w-0">{{ $label }}
                <select name="{{ $key }}" class="field">
                    <option value="">All</option>
                    @foreach($choices as $id=>$name)
                        <option value="{{ $id }}" @selected(isset($filters[$key]) && (int)$filters[$key]===(int)$id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <div class="grid grid-cols-2 items-center gap-2 sm:flex sm:flex-wrap sm:col-span-2 lg:col-span-4">
            <label class="col-span-2 flex min-h-10 items-center gap-2"><input class="size-5 accent-[var(--sky-accent)]" type="checkbox" name="review" value="1" @checked(!empty($filters['review']))> Held only</label>
            <button class="btn btn-primary">Apply filters</button>
            <a class="btn" href="{{ route('payroll.distributor',$month) }}">Clear filters</a>
        </div>
    </form>
    <div class="grid grid-cols-2 gap-3 max-[359px]:grid-cols-1 lg:grid-cols-4">
        <x-kpi label="Gross sales" :value="fmt_rs($totals['gross'],2)" note="Reported in the file" />
        <x-kpi label="Discount" :value="fmt_rs($totals['discount'],2)" note="10% of each gross line" />
        <x-kpi label="Net sales" :value="fmt_rs($totals['net'],2)" note="After discount" />
        <x-kpi label="Pack preview" :value="fmt_rs($totals['preview'],2)" :note="fmt_num($totals['packs']).' eligible packs · '.$totals['held'].' lines held'" />
    </div>
    @if($summary->isNotEmpty())
        <section class="card gap-3">
            <h2 class="card-title">By distributor</h2>
            <div class="table-wrap"><table class="data" data-cards="1 4 2 3 5 6 7">
                <thead><tr><th>Distributor</th><th class="r">Gross</th><th class="r">Discount</th><th class="r">Net sales</th><th class="r">Eligible packs</th><th class="r">Held lines</th><th class="r">Preview (Rs)</th></tr></thead>
                <tbody>
                @foreach($summary as $id=>$row)
                    <tr><td><a class="font-bold" href="{{ route('payroll.distributor',['distributor'=>$id]+$query) }}">{{ $row['name'] }}</a></td>
                    @foreach(['gross','discount','net','packs','held','preview'] as $key)
                        <td class="r">{{ fmt_num($row[$key], in_array($key,['packs','held']) ? 0 : 2) }}</td>
                    @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </section>
    @endif
    <section class="card gap-3">
        <h2 class="card-title">Customer and product details</h2>
        <p class="text-sm text-muted">The rep saved at confirmation gets credit for eligible packs. Bonus packs and held lines earn no preview amount. A later assignment leaves previously confirmed credits unchanged.</p>
        @if (!empty($filters['review']))
            <p class="rounded-xl bg-soft p-3 text-sm">Review the sales month, customer and product against the original PDF. Assignment changes apply to future confirmations only. Leave disputed credit on hold for owner review.</p>
        @endif
        @forelse($details as $row)
            <article class="grid gap-3 border-t border-line py-3 text-sm md:grid-cols-4">
                <div class="min-w-0 break-words"><b>{{ $row['customer'] }}</b><span class="block text-muted">{{ $row['distributor'] }}</span></div>
                <div><b>{{ $row['product'] }}</b><span class="block">{{ $row['rep'] }}</span></div>
                <div>Gross {{ fmt_rs($row['gross'],2) }}<span class="block">Discount {{ fmt_rs($row['discount'],2) }}</span><b>Net {{ fmt_rs($row['gross']-$row['discount'],2) }}</b></div>
                <div>{{ fmt_num($row['units'],2) }} packs × {{ fmt_rs($row['rate'],2) }}
                    @if($row['estimated'])<small>Estimated rate</small>@endif
                    <span class="block text-muted">{{ fmt_num($row['bonus'],2) }} bonus excluded</span>
                    @if($row['reason'])<b class="text-warn">Held · {{ $row['reason'] }}</b>
                    @else<b>Preview {{ fmt_rs($row['amount'],2) }}</b>@endif
                </div>
                @if ($row['reason'])
                    <nav class="flex flex-wrap gap-2 no-print md:col-span-4" aria-label="Check {{ $row['customer'] }} · {{ $row['product'] }}">
                        <a class="btn btn-sm" href="{{ route('imports.index', $month + ['distributor'=>$row['distributor_id']]) }}">Check sales file</a>
                        @can('customers.view')
                            <a class="btn btn-sm" href="{{ route('customers.distributor.index', $month + ['distributor'=>$row['distributor_id'],'q'=>$row['customer']]) }}">Find customer</a>
                            @can('customers.assign')
                                <a class="btn btn-sm" href="{{ route('customers.products.edit', ['customer'=>$row['customer_id']]+$month) }}">Product assignments</a>
                            @endcan
                        @endcan
                    </nav>
                @endif
            </article>
        @empty
            <p>No confirmed distributor sales match these filters.</p>
            <a class="btn" href="{{ route('imports.index',$month) }}">Check distributor files</a>
        @endforelse
        {{ $details->links() }}
    </section>
</x-layouts.app>
