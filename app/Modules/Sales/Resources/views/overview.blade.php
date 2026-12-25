{{-- Sales overview: every sale of the month in one place (our invoices and the distributors' files). --}}
@php
    $q = request()->except(['view', 'page']);
    $notes = [
        'distributors' => 'Monthly difference compares invoiced units after returns and credit notes with units reported sold. It excludes opening stock and bonus packs. A negative number can mean the distributor sold earlier stock.',
        'direct' => 'Your own direct customers, from the invoices you issued them, less returns and credit notes. The medical rep is the one chosen on the invoice.',
    ];
@endphp
<x-layouts.app title="Sales overview" description="Every sale in {{ $period->format('F Y') }}: by distributor and to direct customers.">
    <x-page-header title="Sales overview" sub="Every sale in {{ $period->format('F Y') }} in one place, at trade price. Money in rupees.">
        <a class="btn" href="{{ route('reports.show', ['period' => $period->format('Y-m')]) }}">All reports</a>
        <x-print-export :export="route('sales.export', ['view' => $view] + request()->query())" />
    </x-page-header>

    <div class="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3.5">
        <x-kpi label="Sales total" :value="fmt_rs($headline['sales'])" note="direct + distributor customers" />
        <x-kpi label="Direct customers" :value="fmt_rs($headline['to_direct'])" note="our invoices" />
        <x-kpi label="Distributor customers" :value="fmt_rs($headline['files_net'])" :note="'their files, '.fmt_rs($headline['by_distributors']).' less '.\App\Modules\Sales\Support\DistributorDiscount::PERCENT.'%'" />
        <x-kpi label="Shipped to distributors" :value="fmt_rs($headline['to_distributors'])" note="our invoices, not in sales" />
    </div>

    <nav class="tabs" aria-label="Sales overview">
        @foreach ($views as $key => $label)
            <a href="{{ route('sales.index', ['view' => $key] + ($key === 'direct' ? \Illuminate\Support\Arr::except($q, 'distributor') : $q)) }}" class="tab" @if ($view === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        @can('imports.view')
            <a class="tab" href="{{ route('sales.stock', ['period' => $period->format('Y-m'), 'distributor' => $filters['distributor'] ?: null]) }}">Distributor stock</a>
        @endcan
    </nav>

    <section class="card flex flex-col gap-4" aria-labelledby="ov-h">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="ov-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c2)"><x-icon name="chart" /></span>{{ $views[$view] }}</h2>
            <x-filter-bar :filters="$filters" :keep="['period' => $period->format('Y-m'), 'view' => $view]" :options="array_filter(['distributor' => $view === 'direct' ? null : ['Distributor', $distributors], 'product' => ['Product', $products], 'rep' => ['Medical rep', $reps]])" />
        </div>

        <p class="text-[13px] text-muted">{{ $notes[$view] }}</p>
        @include('sales::_report-table', ['empty' => 'No sales match these filters for '.$period->format('F Y').'.'])
    </section>
    @include('sales::_overview', $analytics)
</x-layouts.app>
