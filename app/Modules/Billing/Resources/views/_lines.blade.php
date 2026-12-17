{{-- Invoice lines table, shared by the screen and the print page. --}}
<div class="table-wrap">
    <table class="data">
        <thead>
        <tr>
            <th scope="col">Product</th><th scope="col" class="r">Units</th><th scope="col" class="r">Bonus</th><th scope="col" class="r">Rate Rs</th><th scope="col" class="r">Net Rs</th>
            <th scope="col" class="r">ST %</th><th scope="col" class="r">Sales tax</th><th scope="col" class="r">WHT %</th><th scope="col" class="r">WHT</th><th scope="col" class="r">Total Rs</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($lines as $l)
            <tr>
                <td class="font-semibold">{{ $l['product_name'] }}
                    @if (filled($l['batch_number'] ?? null))<small class="block font-normal">Batch {{ $l['batch_number'] }}</small>@endif
                    @if (!empty($l['expiry_date']))<small class="block font-normal">Expiry {{ \Carbon\CarbonImmutable::parse($l['expiry_date'])->format('d-m-Y') }}</small>@endif
                    @if (isset($l['retail_price']))<small class="block font-normal text-muted">Retail {{ fmt_rs($l['retail_price'], 2) }}</small>@endif
                    @isset($l['rep_name'])<small class="block font-normal text-muted">{{ $l['rep_name'] }}</small>@endisset @if ((float) $l['units'] == 0 && (float) $l['bonus'] != 0)<span class="block text-[13px] font-normal text-muted">Bonus item</span>@endif</td>
                <td class="r">{{ fmt_num($l['units']) }}</td>
                <td class="r">{{ fmt_num($l['bonus']) }}@if ((float) ($l['bonus_price'] ?? 0) > 0 && (float) $l['bonus'] != 0)<span class="block text-[13px] text-muted">@ {{ fmt_price($l['bonus_price']) }}</span>@endif</td>
                {{-- A bonus item on its own is charged at its bonus price, not the trade price. --}}
                <td class="r">@if ((float) $l['units'] == 0 && (float) $l['bonus'] != 0){{ (float) ($l['bonus_price'] ?? 0) > 0 ? fmt_price($l['bonus_price']) : 'Free' }}@else{{ fmt_price($l['rate']) }}@endif</td>
                <td class="r">{{ fmt_price($l['value']) }}
                    @if ($l['discount_amount'] ?? 0)<small class="block text-muted">Discount {{ fmt_rs($l['discount_amount'], 2) }}</small>@endif</td>
                <td class="r">{{ fmt_pct($l['sales_tax_rate']) }}</td>
                <td class="r">{{ fmt_num($l['sales_tax'], $precision ?? 0) }}</td>
                <td class="r">{{ fmt_pct($l['withholding_tax_rate']) }}</td>
                <td class="r">{{ fmt_num($l['withholding_tax'], $precision ?? 0) }}</td>
                <td class="r font-bold">{{ fmt_num($l['total'], $precision ?? 0) }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot>
        <tr>
            <td>Total</td><td class="r">{{ fmt_num($totals['units']) }}</td><td class="r">{{ fmt_num($totals['bonus']) }}</td><td></td><td class="r">{{ fmt_num($totals['value'], $precision ?? 0) }}</td>
            <td></td><td class="r">{{ fmt_num($totals['sales_tax'], $precision ?? 0) }}</td><td></td><td class="r">{{ fmt_num($totals['withholding_tax'], $precision ?? 0) }}</td><td class="r">{{ fmt_num($totals['total'], $precision ?? 0) }}</td>
        </tr>
        </tfoot>
    </table>
</div>
