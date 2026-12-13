{{-- Sales overview: every sale of the month in one place (our invoices and the distributors' files). --}}
@php
    $q = request()->except(['view', 'page']);
    $notes = [
        'distributors' => 'What you invoiced each distributor (less returns and credit notes), next to what that distributor reports selling on to its customers in its customer-wise file. The difference is roughly what is still with the distributor. A distributor whose file is not confirmed yet shows nothing sold on.',
        'direct' => 'Your own direct customers, from the invoices you issued them, less returns and credit notes. The medical rep is the one chosen on the invoice.',
        'customers' => 'Each distributor’s customers and what they bought, from the confirmed customer-wise files. Statistics only: it never changes stock, the ledger or incentive.',
    ];
@endphp
<x-layouts.app title="Sales overview" description="Every sale in {{ $period->format('F Y') }}: by distributor, direct customers and distributors' customers.">
    <x-page-header title="Sales overview" sub="Every sale in {{ $period->format('F Y') }} in one place, at trade price. Money in rupees.">
        <x-print-button />
        <a href="{{ route('sales.export', ['view' => $view] + request()->query()) }}" class="btn"><x-icon name="download" :size="16" /> Export to Excel</a>
    </x-page-header>

    <div class="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3.5">
        <x-kpi label="We invoiced distributors" :value="fmt_rs($headline['to_distributors'])" note="our invoices" />
        <x-kpi label="We invoiced direct customers" :value="fmt_rs($headline['to_direct'])" note="our invoices" />
        <x-kpi label="Distributors sold on" :value="fmt_rs($headline['by_distributors'])" note="their customer-wise files" />
        <x-kpi label="Distributor customers" :value="fmt_num($headline['customers'])" note="who bought this month" />
    </div>

    <nav class="tabs" aria-label="Sales overview">
        @foreach ($views as $key => $label)
            <a href="{{ route('sales.index', ['view' => $key] + $q) }}" class="tab" @if ($view === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <section class="card flex flex-col gap-4" aria-labelledby="ov-h">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="ov-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c2)"><x-icon name="chart" /></span>{{ $views[$view] }}</h2>
            <form method="get" class="flex flex-wrap items-end gap-2">
                <x-keep-page-size />
                <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                <input type="hidden" name="view" value="{{ $view }}">
                @foreach ([['distributor', 'Distributor', $distributors], ['product', 'Product', $products], ['rep', 'Medical rep', $reps]] as [$name, $label, $options])
                    @continue($name === 'distributor' && $view === 'direct')
                    <div class="flex flex-col gap-1">
                        <label for="f-{{ $name }}" class="label">{{ $label }}</label>
                        <select id="f-{{ $name }}" name="{{ $name }}" class="field min-h-10 w-auto py-1.5" data-autosubmit>
                            <option value="">All</option>
                            @foreach ($options as $o)
                                <option value="{{ $o->id }}" @selected($filters[$name] === $o->id)>{{ $o->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <noscript><button class="btn btn-sm">Apply</button></noscript>
            </form>
        </div>

        @include('sales::_report-table', ['empty' => 'No sales match these filters for '.$period->format('F Y').'.'])

        <p class="text-[12px] text-muted">{{ $notes[$view] }}</p>
    </section>
</x-layouts.app>
