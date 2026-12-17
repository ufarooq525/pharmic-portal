<h3>Company stock at cost</h3>
@can('stock.view')
    @forelse ($b['products']->take(5) as $item)
        <div class="biz-row">
            <a href="{{ route('inventory.card', $q + ['product'=>$item['id']]) }}">{{ $item['name'] }}</a>
            <span>{{ fmt_num($item['closing']) }} packs</span>
            <b>{{ $moneyText($item['value_cost']) }}</b>
        </div>
    @empty
        <p>No stock on hand at this date.</p>
    @endforelse
    @if ($b['products']->count() > 5)<p>Showing the five largest holdings by cost.</p>@endif
@endcan
<p>Includes stock received, returns and adjustments, less goods issued and transferred. Distributor customer sales never reduce company stock again.</p>
@can('stock.view')
    <footer>
        <a class="workspace-link" href="{{ route('reports.show', $report + ['type'=>'stock']) }}">Stock movements for these dates <x-icon name="arrow" /></a>
        <a class="workspace-link" href="{{ route('inventory.index', $q) }}">Inventory · {{ $period->format('F Y') }} <x-icon name="arrow" /></a></footer>
@endcan
