@php($rows = ['direct' => ['Direct customers', $b['channels']['direct'] ?? []], 'files' => ['Distributor customers', $b['files']], 'all' => ['Company total', $b['profitTotal']]])
<h3>Gross profit by channel · Rs</h3>
<div class="biz-matrix biz-six">
    <div><b>Channel</b><b>Net TP</b><b>Ex-FP</b><b>Billed cost</b><b>Profit</b><b>Margin</b></div>
    @foreach ($rows as $key => [$name, $row])
        <div>
            @if ($key === 'direct')
                <a href="{{ route('reports.show', $profitQuery + ['group'=>'account','channel'=>'direct']) }}">{{ $name }}</a>
            @elseif ($key === 'files')
                <a href="{{ route('sales.index', ['period' => $range->to->format('Y-m')]) }}">{{ $name }}</a>
            @else
                <b>{{ $name }}</b>
            @endif
            <span data-label="Net TP">{{ fmt_num($row['value_tp'] ?? 0, 2) }}</span>
            <span data-label="Ex-FP">{{ $key === 'direct' ? fmt_num($row['value_exfp'] ?? 0, 2) : '—' }}</span>
            <span data-label="Billed cost">{{ fmt_num($row['cost'] ?? 0, 2) }}</span>
            <span data-label="Profit">{{ array_key_exists('profit', $row) && $row['profit'] === null ? '—' : fmt_num($row['profit'] ?? 0, 2) }}</span>
            <span data-label="Margin">{{ $percent($row['margin'] ?? null) }}</span>
        </div>
    @endforeach
</div>
@php($shipped = $b['channels']['distributor'] ?? [])
<h3>Shipped to distributors · Rs</h3>
<div class="biz-matrix biz-six">
    <div><b>Channel</b><b>Net TP</b><b>Ex-FP</b><b>Billed cost</b><b>Profit</b><b>Margin</b></div>
    <div>
        <a href="{{ route('reports.show', $profitQuery + ['group'=>'account','channel'=>'distributor']) }}">Invoices to distributors</a>
        <span data-label="Net TP">{{ fmt_num($shipped['value_tp'] ?? 0, 2) }}</span>
        <span data-label="Ex-FP">{{ fmt_num($shipped['value_exfp'] ?? 0, 2) }}</span>
        <span data-label="Billed cost">{{ fmt_num($shipped['cost'] ?? 0, 2) }}</span>
        <span data-label="Profit">{{ array_key_exists('profit', $shipped) && $shipped['profit'] === null ? '—' : fmt_num($shipped['profit'] ?? 0, 2) }}</span>
        <span data-label="Margin">{{ $percent($shipped['margin'] ?? null) }}</span>
    </div>
</div>
@if ($b['profitTotal']['flagged'])
    <p class="text-warn">{{ $b['profitTotal']['flagged'] }} lines are missing a cost. Review them before using these totals.</p>
@endif
<p>Gross profit is net trade price less billed cost: direct customers after their invoice discounts, distributor customers from their customer-wise files after the {{ \App\Modules\Sales\Support\DistributorDiscount::PERCENT }}% discount. Margin divides profit by net trade price. Shipments to distributors are shown apart and not counted. Bonus cost, taxes and incentives are separate.</p>
<footer>
    <a class="workspace-link" href="{{ route('reports.show', $profitQuery + ['group'=>'product']) }}">Profit by product <x-icon name="arrow" /></a>
    <a class="workspace-link" href="{{ route('reports.show', $profitQuery + ['group'=>'items']) }}">Invoice lines <x-icon name="arrow" /></a>
</footer>
