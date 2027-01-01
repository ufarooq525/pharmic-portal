<x-layouts.app title="Batches & expiry">
    <x-page-header title="Batches & expiry" sub="Stock in numbered batches today · {{ today()->format('j M Y') }}">
        <a class="btn" href="{{ route('inventory.index', ['period'=>$period->format('Y-m')]) }}">Stock on hand</a>
    </x-page-header>
    <section class="card" aria-labelledby="batch-list">
        <h2 class="card-title" id="batch-list">Current batches by product</h2>
        <p class="m-0 text-sm text-muted">Earliest expiry first for each product. Open a stock card to see movements and units without a batch number.</p>
        @if ($batches)
            <div class="table-wrap">
                <table class="data" data-cards="1 2 3 4">
                    <thead><tr><th scope="col">Product</th><th scope="col">Batch</th><th scope="col">Expiry</th><th scope="col" class="r">Units</th></tr></thead>
                    <tbody>
                    @foreach ($products as $product)
                        @foreach ($batches[$product->id] ?? [] as $batch)
                            @php
                                $status = \App\Modules\Sales\Repositories\StockBatches::status($batch['expiry']);
                            @endphp
                            <tr>
                                <td><a class="font-bold" href="{{ route('inventory.card', [$product->id, 'period'=>$period->format('Y-m')]) }}" data-drawer="#stock-card" data-force-drawer>{{ $product->name }} · {{ $product->code }}</a></td>
                                <td>{{ $batch['batch'] }}</td>
                                <td>{{ $batch['expiry'] ? \Carbon\CarbonImmutable::parse($batch['expiry'])->format('d-m-Y') : 'No expiry recorded' }}
                                    @if ($status === 'expired')<x-chip tone="bad">Expired</x-chip>
                                    @elseif ($status === 'soon')<x-chip tone="warn">Expires soon</x-chip>@endif
                                </td>
                                <td class="r">{{ fmt_num($batch['units']) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-empty>No numbered batches have stock remaining.</x-empty>
        @endif
    </section>
</x-layouts.app>
