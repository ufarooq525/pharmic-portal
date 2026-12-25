{{-- One product's stock card for the month. Opens in the inventory page's drawer (#stock-card); also works as a page on its own. --}}
@php
    $q = ['period' => $period->format('Y-m')];
@endphp
<!doctype html>
<html lang="en" data-theme="light">
<head>
    @include('partials.icons')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Stock card · {{ $product->name }} · {{ $period->format('F Y') }}</title>
    <meta name="robots" content="noindex, nofollow, noarchive">
    @include('partials.view-transition-guard')
    @vite(['resources/css/app.css'])
</head>
<body class="mx-auto flex max-w-[760px] flex-col gap-5 p-6">
<section id="stock-card" class="card flex flex-col gap-4">
    <h2 class="card-title">Stock card · {{ $product->name }}</h2>
    <p class="m-0 text-[13px] text-muted">{{ $period->format('F Y') }}{{ $product->code ? ' · Code '.$product->code : '' }}</p>

    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
        @foreach ([['Opening', $card['opening']], ['In', $card['in']], ['Out', $card['out']], ['Closing', $card['closing']]] as [$label, $value])
            <div class="flex flex-col gap-0.5 rounded-2xl bg-sunk px-3.5 py-2.5">
                <span class="text-[13px] font-bold text-muted">{{ $label }}</span>
                <span class="num text-[18px] font-semibold">{{ fmt_num($value) }}</span>
            </div>
        @endforeach
    </div>

    @if ($card['rows'])
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th scope="col">Date</th><th scope="col">Movement</th><th scope="col" class="r">In</th><th scope="col" class="r">Out</th><th scope="col" class="r">Balance</th></tr></thead>
                <tbody>
                <tr><td class="num text-muted">1 {{ $period->format('M') }}</td><td class="font-semibold">Opening balance</td><td class="r"></td><td class="r"></td><td class="r font-bold">{{ fmt_num($card['opening']) }}</td></tr>
                @foreach ($card['rows'] as $r)
                    <tr>
                        <td class="whitespace-nowrap text-muted tabular-nums">{{ $r['date']->format('j M') }}</td>
                        <td><span class="font-semibold">{{ $r['type']?->label() ?? 'Movement' }}</span>@if ($r['detail'])<span class="block text-[13px] text-muted">{{ $r['detail'] }}</span>@endif
                            <span class="block text-[12px] text-muted">Created {{ fmt_timestamp($r['created_at']) }}</span>
                        </td>
                        <td class="r text-ok">{{ $r['units'] > 0 ? fmt_num($r['units']) : '' }}</td>
                        <td class="r">{{ $r['units'] < 0 ? fmt_num(-$r['units']) : '' }}</td>
                        <td class="r font-bold">{{ fmt_num($r['balance']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <x-empty>No stock moved for {{ $product->name }} in {{ $period->format('F Y') }}. Closing stock is the opening balance.</x-empty>
    @endif

    <h3 class="m-0 text-[15px] font-bold">Batches in stock now</h3>
    @if ($stock['batches'])
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th scope="col">Batch</th><th scope="col">Expiry</th><th scope="col" class="r">Units</th></tr></thead>
                <tbody>
                @foreach ($stock['batches'] as $b)
                    <tr>
                        <td class="font-semibold">{{ $b['batch'] }}</td>
                        <td class="num">{{ $b['expiry'] ? \Carbon\CarbonImmutable::parse($b['expiry'])->format('d-m-Y') : '–' }}
                            @if (\App\Modules\Sales\Repositories\StockBatches::status($b['expiry']) === 'expired')
                                <x-chip tone="bad">Expired</x-chip>
                            @elseif (\App\Modules\Sales\Repositories\StockBatches::status($b['expiry']) === 'soon')
                                <x-chip tone="warn">Expires soon</x-chip>
                            @endif
                        </td>
                        <td class="r">{{ fmt_num($b['units']) }}</td>
                    </tr>
                @endforeach
                @if ($stock['unbatched'] != 0)
                    <tr><td class="text-muted" colspan="2">No batch (starting stock, older entries, transfers out)</td><td class="r">{{ fmt_num($stock['unbatched']) }}</td></tr>
                @endif
                </tbody>
            </table>
        </div>
        <p class="m-0 text-[13px] text-muted">An invoice takes the earliest expiry first; staff can pick another batch on the line. A line bigger than its batch continues from the next earliest expiry.</p>
    @else
        <x-empty>No batches recorded for {{ $product->name }} yet. Enter the batch and expiry when you receive stock.</x-empty>
    @endif

    <div class="flex flex-wrap gap-2">
        @if ($canReceive)
            <a href="{{ route('inventory.index', $q + ['product' => $product->id]) }}#receive" data-drawer="#receive" data-drawer-title="Receive stock" class="btn btn-primary btn-sm"><x-icon name="plus" :size="16" /> Receive stock</a>
        @endif
        @if ($canEditRates)
            <a href="{{ route('products.index', $q + ['edit' => $product->id]) }}#rate-form" data-drawer="#rate-form" data-drawer-title="Rates for {{ $product->name }}" class="btn btn-sm"><x-icon name="pencil" :size="16" /> Edit rates and taxes</a>
        @endif
    </div>
</section>
</body>
</html>
