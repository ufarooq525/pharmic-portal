{{-- Sales overview: every sale of the month in one place (our invoices and the distributors' files). --}}
@php
    $q = request()->except(['view', 'page']);
    $notes = [
        'distributors' => 'What you invoiced each distributor (less returns and credit notes), next to what that distributor reports selling on in its customer-wise file. Difference = we invoiced minus they sold on: roughly what is still with the distributor; a minus (in red) means they report selling more than you invoiced. "No file" means their file for the month is not confirmed yet.',
        'direct' => 'Your own direct customers, from the invoices you issued them, less returns and credit notes. The medical rep is the one chosen on the invoice.',
    ];
@endphp
<x-layouts.app title="Sales overview" description="Every sale in {{ $period->format('F Y') }}: by distributor and to direct customers.">
    <x-page-header title="Sales overview" sub="Every sale in {{ $period->format('F Y') }} in one place, at trade price. Money in rupees.">
        <a class="btn" href="{{ route('reports.show', ['period' => $period->format('Y-m')]) }}">All reports</a>
        <x-print-export :export="route('sales.export', ['view' => $view] + request()->query())" />
    </x-page-header>

    <div class="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3.5">
        <x-kpi label="Company invoices · Distributors" :value="fmt_rs($headline['to_distributors'])" note="our invoices" />
        <x-kpi label="Company invoices · Direct customers" :value="fmt_rs($headline['to_direct'])" note="our invoices" />
        <x-kpi label="Distributor-reported sales" :value="fmt_rs($headline['by_distributors'])" note="their customer-wise files" />
    </div>

    <nav class="tabs" aria-label="Sales overview">
        @foreach ($views as $key => $label)
            <a href="{{ route('sales.index', ['view' => $key] + ($key === 'direct' ? \Illuminate\Support\Arr::except($q, 'distributor') : $q)) }}" class="tab" @if ($view === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <section class="card flex flex-col gap-4" aria-labelledby="ov-h">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="ov-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c2)"><x-icon name="chart" /></span>{{ $views[$view] }}</h2>
            <x-filter-bar :filters="$filters" :keep="['period' => $period->format('Y-m'), 'view' => $view]" :options="array_filter(['distributor' => $view === 'direct' ? null : ['Distributor', $distributors], 'product' => ['Product', $products], 'rep' => ['Medical rep', $reps]])" />
        </div>

        @include('sales::_report-table', ['empty' => 'No sales match these filters for '.$period->format('F Y').'.'])

        <p class="text-[13px] text-muted">{{ $notes[$view] }}</p>
    </section>
    @include('sales::_overview', $analytics)
</x-layouts.app>
