@php
    $format = fn ($value, $kind) => match (true) {
        $value === null || $value === '' => '–',
        $kind === 'money' => fmt_num($value),
        $kind === 'num' => fmt_num($value),
        $kind === 'pct' => fmt_pct($value),
        default => $value,
    };
    $numeric = fn ($kind) => in_array($kind, ['num', 'money', 'pct'], true);
    $tabs = ['sales' => 'Sales', 'bonus' => 'Bonus', 'incentive' => 'Incentive', 'taxes' => 'Sales tax & WHT', 'customers' => 'Customer-wise (verify)'];
    $fromFiles = $type === 'customers';
    $source = $fromFiles ? 'from the distributors’ confirmed files, to verify' : 'from issued invoices, less returns and credit notes';
@endphp
<x-layouts.app :title="$titles[$type]" description="{{ $titles[$type] }} for {{ $period->format('F Y') }}, {{ $source }}.">
    <x-page-header title="Reports" sub="{{ $period->format('F Y') }}, {{ $source }}. Money in rupees.">
        <a href="{{ route('reports.export', ['type' => $type] + request()->query()) }}" class="btn">Export CSV</a>
    </x-page-header>

    <nav class="tabs" aria-label="Reports">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('reports.show', ['type' => $key] + request()->query()) }}" class="tab" @if ($type === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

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

        @if ($rows->isNotEmpty())
            <div class="table-wrap">
                <table class="data">
                    <thead>
                    <tr>
                        @foreach ($columns as [$label, $kind])
                            <th scope="col" @class(['r' => $numeric($kind)])>{{ $label }}</th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            @foreach ($columns as $key => [$label, $kind])
                                <td @class(['r' => $numeric($kind), 'font-semibold' => $loop->first])>{{ $format($row[$key] ?? null, $kind) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr>
                        @foreach ($columns as $key => [$label, $kind])
                            <td @class(['r' => $numeric($kind)])>{{ $loop->first ? ($rows->hasPages() ? 'Total, all pages' : 'Total') : ($totals[$key] !== null ? $format($totals[$key], $kind) : '') }}</td>
                        @endforeach
                    </tr>
                    </tfoot>
                </table>
            </div>
            {{ $rows->links() }}
        @else
            <x-empty>{{ $fromFiles ? 'No confirmed sales' : 'No invoices' }} match these filters for {{ $period->format('F Y') }}.</x-empty>
        @endif

        @if ($type === 'incentive')
            <p class="text-[12px] text-muted">Incentive comes from the company’s own invoices, not the distributors’ files: Ex-FP value × the product’s incentive % on the invoice date, credited to the medical rep chosen on each invoice. Return invoices and credit notes take it back.</p>
        @elseif ($type === 'bonus')
            <p class="text-[12px] text-muted">Bonus units given free on each invoice, valued at cost and at Ex-FP. Bonus taken back on a return invoice or credit note shows as negative.</p>
        @elseif ($type === 'taxes')
            <p class="text-[12px] text-muted">Sales tax and withholding tax charged on each invoice: the trade-price value at the product’s rates on the invoice date. Returns and credit notes take them back.</p>
        @elseif ($fromFiles)
            <p class="text-[12px] text-muted">What each distributor reports selling to its customers, from their confirmed monthly files (and direct customers’ invoices). Use it to check their figures; it does not change stock, the ledger, the other reports or incentive.</p>
        @endif
    </section>
</x-layouts.app>
