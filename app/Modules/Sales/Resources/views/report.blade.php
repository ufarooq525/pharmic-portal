@php
    $tabs = ['sales' => 'Sales', 'bonus' => 'Bonus', 'incentive' => 'Incentive', 'taxes' => 'Sales tax & WHT'];
    $fromFiles = $type === 'customers';
    $source = $fromFiles ? 'from the distributors’ confirmed customer-wise files' : 'from issued invoices, less returns and credit notes';
@endphp
<x-layouts.app :title="$titles[$type]" description="{{ $titles[$type] }} for {{ $period->format('F Y') }}, {{ $source }}.">
    <x-page-header :title="$fromFiles ? 'Customer-wise sales' : 'Reports'" sub="{{ $period->format('F Y') }}, {{ $source }}. Money in rupees.">
        <x-print-button />
        <a href="{{ route('reports.export', ['type' => $type] + request()->query()) }}" class="btn"><x-icon name="download" :size="16" /> Export to Excel</a>
    </x-page-header>

    @unless ($fromFiles)
        <nav class="tabs" aria-label="Reports">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('reports.show', ['type' => $key] + request()->query()) }}" class="tab" @if ($type === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endunless

    <section class="card flex flex-col gap-4" aria-labelledby="rep-h">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="rep-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c2)"><x-icon name="chart" /></span>{{ $titles[$type] }}</h2>
            <form method="get" class="flex flex-wrap items-end gap-2">
            <x-keep-page-size />
                <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                @foreach ([['distributor', 'Distributor', $distributors], ['product', 'Product', $products], ['rep', 'Medical rep', $reps]] as [$name, $label, $options])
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

        @include('sales::_report-table', ['empty' => ($fromFiles ? 'No confirmed files' : 'No invoices').' match these filters for '.$period->format('F Y').'.'])

        @if ($type === 'incentive')
            <p class="text-[12px] text-muted">Incentive comes from the company’s own invoices, not the distributors’ files: Ex-FP value × the product’s incentive % on the invoice date, credited to the medical rep chosen on each invoice. Return invoices and credit notes take it back.</p>
        @elseif ($type === 'bonus')
            <p class="text-[12px] text-muted">Bonus units given free on each invoice, valued at cost and at Ex-FP. Bonus taken back on a return invoice or credit note shows as negative.</p>
        @elseif ($type === 'taxes')
            <p class="text-[12px] text-muted">Sales tax and withholding tax charged on each invoice: the trade-price value at the product’s rates on the invoice date. Returns and credit notes take them back.</p>
        @elseif ($fromFiles)
            <p class="text-[12px] text-muted">What each distributor reports selling to its customers, from their confirmed customer-wise files. It is kept separate: it never changes stock, the ledger, your invoice reports or incentive. Medical reps are assigned to these customers under Distributor customers.</p>
        @endif
    </section>
</x-layouts.app>
