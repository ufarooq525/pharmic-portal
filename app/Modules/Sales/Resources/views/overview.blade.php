@php
    $analysis = $view === 'analysis';
    $title = $analysis ? 'Sales analysis' : 'Sales overview';
    $month = ['period' => $period->format('Y-m')];
    $q = $month + request()->only(['distributor', 'product', 'rep', 'per_page']);
    // An explicit All overrides a previously remembered distributor when leaving analysis.
    $comparison = $analysis ? $q + ['distributor' => 0] : $q;
    $options = array_filter([
        'distributor' => $view === 'direct' ? null : ['Distributor', $distributors],
        'product' => ['Product', $products],
        'rep' => ['Medical rep', $reps],
    ]);
    $active = collect($options)->filter(fn ($option, $key) => $filters[$key])
        ->map(fn ($option, $key) => $option[0].' · '.$option[1]->firstWhere('id', $filters[$key])?->name);
    $sub = $period->format('F Y').' · '.($analysis ? 'Company invoices, distributor files and stock cover' : 'Monthly sales at trade price');
@endphp
<x-layouts.app :title="$title" :description="$sub">
    <x-page-header :title="$title" :sub="$sub">
        <a class="btn" href="{{ route('reports.show', $month) }}">All reports</a>
        @if ($analysis)
            <a href="{{ request()->fullUrlWithQuery(['print' => 1]) }}" target="_blank" rel="noopener" class="btn"><x-icon name="printer" :size="16" /> Print / PDF</a>
        @else
            <x-print-export :export="route('sales.export', ['view' => $view] + $q)" />
        @endif
    </x-page-header>

    <div class="sales-tools no-print">
        <nav class="tabs" aria-label="Sales overview">
            @foreach ($views as $key => $label)
                <a href="{{ route('sales.index', ['view' => $key] + ($key === 'direct' ? \Illuminate\Support\Arr::except($q, 'distributor') : $comparison)) }}" class="tab" @if ($view === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            <a class="tab" href="{{ route('sales.analysis', $q) }}" @if ($analysis) aria-current="page" @endif>Sales analysis</a>
            @can('imports.view')
                <a class="tab" href="{{ route('sales.stock', $month + ['distributor' => $filters['distributor'] ?: null]) }}">Distributor stock</a>
            @endcan
        </nav>
        <button class="btn register-filter-toggle" type="button" aria-controls="register-filters" aria-expanded="false">
            Filters @if ($active->isNotEmpty()) ({{ $active->count() }}) @endif <span aria-hidden="true">▾</span>
        </button>
        <x-filter-bar id="register-filters" :filters="$filters" :keep="$analysis ? $month : $month + ['view' => $view]" :options="$options" :show-scope="false" />
        @if ($active->isNotEmpty())
            <div class="sales-active">
                <span>{{ $active->join(' / ') }}</span>
                <a href="{{ request()->fullUrlWithQuery(['distributor' => 0, 'product' => null, 'rep' => null, 'page' => null]) }}">Clear filters</a>
            </div>
        @endif
    </div>
    @if ($active->isNotEmpty())
        <p class="hidden print:block">{{ $active->join(' / ') }}</p>
    @endif

    @if ($analysis)
        @include('sales::_overview', $analytics)
    @else
        <section class="sales-summary" aria-label="Monthly sales at trade price">
            <div class="sales-total">
                <span>Sales total</span>
                <strong>{{ fmt_rs($headline['sales'], 2) }}</strong>
                <small>Direct + net distributor sales</small>
            </div>
            <div>
                <span>Direct customers</span>
                <strong>{{ fmt_rs($headline['to_direct'], 2) }}</strong>
                <small>Invoices less returns and credit notes</small>
            </div>
            <div>
                <span>Distributor customers</span>
                <strong>{{ fmt_rs($headline['files_net'], 2) }}</strong>
                <small>Files {{ fmt_rs($headline['by_distributors'], 2) }} less {{ \App\Modules\Sales\Support\DistributorDiscount::PERCENT }}%</small>
            </div>
            <div class="sales-shipped">
                <x-icon name="truck" :size="17" />
                <span>Shipped to distributors</span>
                <b>{{ fmt_rs($headline['to_distributors'], 2) }}</b>
                <small>Excluded from the sales total</small>
            </div>
        </section>

        <section class="card sales-comparison" aria-labelledby="ov-h">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="ov-h" class="card-title">{{ $views[$view] }}</h2>
                @if ($view === 'distributors')
                    @can('imports.view')
                        <a class="font-bold text-accent-text no-print" href="{{ route('imports.index', $month + ['distributor' => $filters['distributor']]) }}">Check distributor files →</a>
                    @endcan
                @endif
            </div>
            @if ($view === 'distributors')
                <p class="text-[13px] text-muted">Reported sales here are before the {{ \App\Modules\Sales\Support\DistributorDiscount::PERCENT }}% discount. The difference is units invoiced minus units sold, excluding bonus. Distributors may sell earlier stock.</p>
            @else
                <p class="text-[13px] text-muted">Direct invoices less returns and credit notes. The medical rep comes from the invoice.</p>
            @endif
            @include('sales::_report-table', [
                'empty' => 'No sales match these filters for '.$period->format('F Y').'.',
                'cardColumns' => $view === 'direct' ? '1 2 7' : '1 3 5',
            ])
        </section>
    @endif
</x-layouts.app>
