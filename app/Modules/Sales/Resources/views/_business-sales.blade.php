<h3>Company invoices · Rs</h3>
<div class="biz-matrix">
    <div><b>Channel</b><b>Gross TP</b><b>Discount</b><b>Net TP</b></div>
    @foreach (['direct'=>'Direct customers','distributor'=>'Distributors','all'=>'Company total'] as $channel=>$name)
        @php($row = $channel === 'all' ? $sales : ($b['channels'][$channel] ?? []))
        <div>
            <a href="{{ route('reports.show', $profitQuery + ['group'=>'items','channel'=>$channel==='all'?null:$channel]) }}">{{ $name }}</a>
            @foreach (['gross_tp'=>'Gross TP','discount'=>'Discount','value_tp'=>'Net TP'] as $col=>$caption)
                <span data-label="{{ $caption }}">{{ fmt_num($row[$col] ?? 0, 2) }}</span>
            @endforeach
        </div>
    @endforeach
</div>
<p>Trade price (TP / DP) includes charged bonus packs. Net sales reflect discounts, returns and credit notes before taxes. Distributor resales stay separate.</p>
<footer><a class="workspace-link" href="{{ route('reports.show', $profitQuery + ['group'=>'items']) }}">View invoice lines <x-icon name="arrow" /></a></footer>
