@php($rows = ['direct' => ['Direct customers', $b['channels']['direct'] ?? []], 'files' => ['Distributor customers', $b['channels']['files'] ?? []], 'all' => ['Sales total', $sales]])
<h3>Company sales · Rs</h3>
<div class="biz-matrix">
    <div><b>Channel</b><b>Gross TP</b><b>Discount</b><b>Net TP</b></div>
    @foreach ($rows as $key => [$name, $row])
        <div>
            @if ($key === 'direct')
                <a href="{{ route('reports.show', $profitQuery + ['group'=>'items','channel'=>'direct']) }}">{{ $name }}</a>
            @elseif ($key === 'files')
                <a href="{{ route('reports.show', $profitQuery + ['group'=>'items','channel'=>'files']) }}">{{ $name }}</a>
            @else
                <b>{{ $name }}</b>
            @endif
            @foreach (['gross_tp'=>'Gross TP','discount'=>'Discount','value_tp'=>'Net TP'] as $col=>$caption)
                <span data-label="{{ $caption }}">{{ fmt_num($row[$col] ?? 0, 2) }}</span>
            @endforeach
        </div>
    @endforeach
</div>
@php($shipped = $b['channels']['distributor'] ?? [])
<h3>Shipped to distributors · Rs</h3>
<div class="biz-matrix">
    <div><b>Channel</b><b>Gross TP</b><b>Discount</b><b>Net TP</b></div>
    <div>
        <a href="{{ route('reports.show', $profitQuery + ['group'=>'items','channel'=>'distributor']) }}">Invoices to distributors</a>
        @foreach (['gross_tp'=>'Gross TP','discount'=>'Discount','value_tp'=>'Net TP'] as $col=>$caption)
            <span data-label="{{ $caption }}">{{ fmt_num($shipped[$col] ?? 0, 2) }}</span>
        @endforeach
    </div>
</div>
<p>Sales are direct-customer invoices plus what distributors sold on to their customers (their customer-wise files), less the {{ \App\Modules\Sales\Support\DistributorDiscount::PERCENT }}% distributor discount. Invoices to distributors move stock and add to their balance but are not counted as sales. Trade price (TP / DP) includes charged bonus packs; net figures reflect discounts, returns and credit notes before taxes.</p>
<footer><a class="workspace-link" href="{{ route('reports.show', $profitQuery + ['group'=>'items']) }}">View invoice lines <x-icon name="arrow" /></a></footer>
