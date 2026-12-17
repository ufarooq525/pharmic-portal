{{-- Inventory banner and tabs, shared by Stock on hand, Stock received and Products & prices. --}}
@php($canReceiveStock = auth()->user()->can('stock.receive'))
<x-page-header title="Inventory" sub="Review stock, deliveries and product prices.">
    @if ($canReceiveStock)
        <a href="{{ route('inventory.index', ['period' => $period->format('Y-m')]) }}#receive" data-drawer="#receive" data-drawer-title="Receive stock" class="btn btn-primary">+ Receive stock</a>
    @endif
    @if(auth()->user()->can('ledger.view') && auth()->user()->visibleDistributorIds() === null)
        <a class="btn" href="{{ route('suppliers.index',['period'=>$period->format('Y-m')]) }}">Supplier ledger</a>
    @endif
</x-page-header>
<x-page-tabs page="inventory" :current="$tab" />
<p class="text-sm text-muted">{{ $sub }}</p>
