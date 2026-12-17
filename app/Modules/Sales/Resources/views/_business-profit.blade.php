<h3>Gross profit by channel · Rs</h3>
<div class="biz-matrix biz-six">
    <div><b>Channel</b><b>Net TP</b><b>Ex-FP</b><b>Billed cost</b><b>Profit</b><b>Margin</b></div>
    @foreach (['direct'=>'Direct customers','distributor'=>'Distributors','all'=>'Company total'] as $channel=>$name)
        @php($row = $channel === 'all' ? $sales : ($b['channels'][$channel] ?? []))
        <div>
            <a href="{{ route('reports.show', $profitQuery + ['group'=>'account','channel'=>$channel==='all'?null:$channel]) }}">{{ $name }}</a>
            <span data-label="Net TP">{{ fmt_num($row['value_tp'] ?? 0, 2) }}</span>
            <span data-label="Ex-FP">{{ fmt_num($row['value_exfp'] ?? 0, 2) }}</span>
            <span data-label="Billed cost">{{ fmt_num($row['cost'] ?? 0, 2) }}</span>
            <span data-label="Profit">{{ ($row['flagged'] ?? 0) ? '—' : fmt_num($row['profit'] ?? 0, 2) }}</span>
            <span data-label="Margin">{{ $percent($row['margin'] ?? null) }}</span>
        </div>
    @endforeach
</div>
@if ($sales['flagged'])
    <p class="text-warn">{{ $sales['review'] }}. Review the invoice lines before using these totals.</p>
@endif
<p>Gross profit uses billed packs at Ex-FP less billed cost. Margin divides that profit by Ex-FP. Bonus cost, taxes, discounts and incentives are separate.</p>
<footer>
    <a class="workspace-link" href="{{ route('reports.show', $profitQuery + ['group'=>'product']) }}">Profit by product <x-icon name="arrow" /></a>
    <a class="workspace-link" href="{{ route('reports.show', $profitQuery + ['group'=>'items']) }}">Invoice lines <x-icon name="arrow" /></a>
</footer>
