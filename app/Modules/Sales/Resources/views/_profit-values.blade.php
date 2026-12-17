<dl class="profit-values">
    @foreach (['rate'=>'Trade price (DP)','cost_price'=>'Cost per pack','exfp_price'=>'Ex-FP per pack','per_pack'=>'Profit per pack',
        'gross_tp'=>'Gross TP','discount'=>'TP discount','value_tp'=>'Net TP','sales_tax'=>'Sales tax','withholding_tax'=>'WHT','billed'=>'Billed incl. taxes',
        'cost'=>'Billed cost','value_exfp'=>'Ex-FP value','profit'=>'Gross profit','bonus'=>'Bonus units','bonus_value'=>'Charged bonus in TP','bonus_cost'=>'Bonus cost','incentive'=>'Rep incentive'] as $field=>$caption)
        @if (array_key_exists($field,$values) && (!in_array($field,['rate','exfp_price','cost_price','per_pack']) || isset($values['invoice_id'])))
            <div><dt>{{ $caption }}</dt><dd>{{ $field==='bonus' ? fmt_num($values[$field]) : $show($values[$field]) }}</dd></div>
        @endif
    @endforeach
</dl>
