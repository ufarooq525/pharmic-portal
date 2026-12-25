{{-- $percent is the lines' shared %, or null when lines have different discounts. --}}
@if ($discount != 0)
    <div><dt>Before discount</dt><dd>{{ fmt_rs($value + $discount, 2) }}</dd></div>
    <div data-discount-total><dt>TP discount{{ $percent !== null ? ' ('.fmt_pct($percent, 2).')' : '' }}</dt><dd>{{ fmt_rs(-$discount, 2) }}</dd></div>
    <div><dt>Before tax</dt><dd>{{ fmt_rs($value, 2) }}</dd></div>
@endif
