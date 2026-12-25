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
@can('ledger.view')
    @foreach (['discount_claim' => 'Discount claims by account', 'bonus_claim' => 'Bonus claims by account'] as $type => $heading)
        @if ($b['claimsByAccount']->has($type))
            <h3>{{ $heading }}</h3>
            @foreach ($b['claimsByAccount'][$type] as $claim)
                <div class="biz-row">
                    <span><a href="{{ route('ledger.index', $q + ['account'=>$claim->account,'from'=>$range->from->toDateString(),'to'=>$range->to->toDateString()]) }}">{{ $claim->name }}</a> <small>({{ $claim->entries }})</small></span>
                    <b>{{ $moneyText($claim->amount) }}</b>
                </div>
            @endforeach
        @endif
    @endforeach
@endcan
<p>Only payments count as collections. Claims also reduce the account balance. The collector can be different from the seller.</p>
@can('ledger.view')
    <footer><a class="workspace-link" href="{{ route('ledger.index', $q) }}">Accounts ledger <x-icon name="arrow" /></a>
    <a class="workspace-link" href="{{ route('ledger.direct', $q + ['from'=>$range->from->toDateString(),'to'=>$range->to->toDateString()]) }}">Direct sales statement <x-icon name="arrow" /></a></footer>
@endcan
