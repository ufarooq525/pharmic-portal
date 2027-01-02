@php
    $q = ['period' => $period->format('Y-m')];
    $productId = request()->integer('product');
@endphp
<x-layouts.app title="Combined inventory">
    <x-page-header title="Combined inventory" :sub="'Closing stock in packs, including bonus · '.$period->format('F Y')">
        @if ($distributor && auth()->user()->can('dashboard.view'))
            <a class="btn" href="{{ route('sales.stock', $q + ['distributor' => $distributor->id]) }}">View distributor stock</a>
        @endif
    </x-page-header>
    <x-page-tabs page="inventory" current="combined" />
    @if ($distributors->isEmpty())
        <section class="card"><x-empty>No distributors are available for this account.</x-empty></section>
    @elseif ($products->isEmpty())
        <section class="card"><x-empty>No products yet.</x-empty></section>
    @else
        <section class="card gap-4" aria-label="Combined stock in packs">
            <form method="get" action="{{ route('inventory.combined') }}" class="flex flex-wrap items-end gap-3 no-print" aria-label="Filter combined inventory">
                <input type="hidden" name="period" value="{{ $q['period'] }}">
                <label class="grid min-w-0 flex-1 gap-1 max-sm:basis-full">Product
                    <select class="field w-full" name="product" data-search>
                        <option value="">All products</option>
                        @foreach ($products as $product)
                            <option value="{{ $product['id'] }}" @selected($productId === $product['id'])>{{ $product['name'] }} · {{ $product['code'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid min-w-0 flex-1 gap-1 max-sm:basis-full">Distributor
                    <select class="field w-full" name="distributor" data-search>
                        <option value="">All distributors</option>
                        @foreach ($distributors as $account)
                            <option value="{{ $account->id }}" @selected($distributor?->is($account))>{{ $account->name }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="btn btn-primary">Apply filters</button>
                @if ($distributor || $productId)
                    <a class="btn" href="{{ route('inventory.combined', $q) }}">Clear filters</a>
                @endif
            </form>
            @if ($distributor || $productId)
                <p class="m-0 font-bold" role="status">{{ $productId ? $rows->first()['name'] : 'All products' }} · {{ $distributor?->name ?? 'All distributors' }}</p>
            @endif
            @include('sales::_combined-stock', ['selected' => $distributor])
        </section>
    @endif
</x-layouts.app>
