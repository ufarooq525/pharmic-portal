<h3>{{ fmt_num($b['receipts']) }} {{ str('payment')->plural($b['receipts']) }} received</h3>
@can('ledger.view')
    @foreach ($b['collectors'] as $collector)
        <div class="biz-row">
            <span>{{ $collector->name ?? 'Collector not recorded' }} <small>({{ $collector->receipts }})</small></span>
            <b>{{ $moneyText($collector->amount) }}</b>
        </div>
    @endforeach
@endcan
<div class="biz-pair">
    <span>Discount claims<b>{{ $moneyText($b['discountClaims']) }}</b></span>
    <span>Bonus claims<b>{{ $moneyText($b['bonusClaims']) }}</b></span>
</div>
<p>Only payments count as collections. Claims also reduce the account balance. The collector can be different from the seller.</p>
@can('ledger.view')
    <footer><a class="workspace-link" href="{{ route('ledger.index', $q) }}">Accounts ledger <x-icon name="arrow" /></a>
    <a class="workspace-link" href="{{ route('ledger.direct', $q + ['from'=>$range->from->toDateString(),'to'=>$range->to->toDateString()]) }}">Direct sales statement <x-icon name="arrow" /></a></footer>
@endcan
