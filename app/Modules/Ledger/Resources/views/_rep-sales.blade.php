<section class="card gap-4" aria-labelledby="rep-sales-h">
    <h2 id="rep-sales-h" class="card-title">{{ $repLabel($rep) }} · sales {{ $range->label() }}</h2>
    <p class="m-0 text-sm text-muted">Sales and collections cover this rep across all customers and collectors in the date range. Customer and collector filters apply on the other tabs.</p>
    <div class="direct-stats grid grid-cols-2 gap-3 sm:grid-cols-4">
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
        Sales use trade price less discount, before tax. Distributor sales come from confirmed files. Only the distributor’s own invoices affect its balance.
        Collected and Due include tax.
        @can('dashboard.view')<a href="{{ route('reports.performance', $month + ['rep' => $rep]) }}">Rep performance</a> breaks these sales down by product and month.@endcan
    </p>
</section>
