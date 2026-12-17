<h3>Customer and distributor balances</h3>
<div class="biz-pair">
    <span>To collect<b>{{ $moneyText($b['outstanding']) }}</b></span>
    <span>Paid in advance<b>{{ $moneyText($b['advances']) }}</b></span>
</div>
@if (!$b['owing'])
    <p>No accounts owe money at this date.</p>
@elseif ($b['debtors']->isNotEmpty())
    <h3>Largest balances</h3>
    @foreach ($b['debtors'] as $entry)
        <div class="biz-row">
            <a href="{{ route('ledger.index', $q + ['account'=>$entry['account']->key(),'from'=>$range->from->toDateString(),'to'=>$range->to->toDateString()]) }}">{{ $entry['account']->name() }}</a>
            <b>{{ $moneyText($entry['balance']) }}</b>
        </div>
    @endforeach
@endif
<p>Includes balances carried forward. Advances stay with the account that paid them.</p>
@can('ledger.view')
    <footer><a class="workspace-link" href="{{ route('ledger.index', $q) }}">Open accounts ledger <x-icon name="arrow" /></a></footer>
@endcan
