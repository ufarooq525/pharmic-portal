@php
    $asOf = $period->endOfMonth();
@endphp
<x-layouts.app title="Inventory · Products & prices" description="Products with their prices, sales tax and withholding tax rates.">
    @include('sales::_inventory-header', ['tab' => 'products', 'sub' => 'Your product list and what each one costs and sells for: prices, sales tax, withholding tax, incentive and bonus scheme. Set up once; change a price only when it changes, from the date it starts.'])

    <section class="card flex flex-col gap-4" aria-labelledby="p-h">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="p-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c3)"><x-icon name="pill" /></span>Products, prices and taxes for {{ $period->format('F Y') }}</h2>
            @if ($canEdit)
                <a href="{{ request()->fullUrlWithQuery(['edit_rows' => $editRows ? null : 1, 'edit' => null]) }}" class="btn btn-sm">{{ $editRows ? 'Done editing' : 'Edit in table' }}</a>
            @endif
        </div>
        <p class="m-0 text-[13px] text-muted">
            Each product carries its own prices, sales tax rate and withholding tax rate. A change is saved with the date it starts, so earlier months keep their own rates.
            @if ($editRows) A row saved here applies from the date in its “From” column ({{ $period->startOfMonth()->format('j M Y') }}, or the day a rate starting later this month begins); to start a rate on another day, use the pencil. @endif
        </p>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th scope="col">Product</th><th scope="col" class="r">Ex-FP</th><th scope="col" class="r">Trade price</th><th scope="col" class="r">Cost</th>
                    <th scope="col" class="r">Sales tax</th><th scope="col" class="r">WHT</th><th scope="col" class="r">Incentive</th><th scope="col" class="r">Bonus scheme</th>
                    <th scope="col">From</th><th scope="col">Names in files</th>@if ($canEdit)<th scope="col"><span class="sr-only">Change</span></th>@endif
                </tr>
                </thead>
                <tbody>
                @foreach ($productsPage as $product)
                    @php($rate = $product->rateOn($asOf))
                    <tr>
                        <td class="font-bold">{{ $product->name }}</td>
                        @if ($editRows)
                            {{-- The row's figures saved as the month's rate --}}
                            @php($f = 'rate-'.$product->id)
                            {{-- Saved on the shown rate's own start when it begins within this month, so the days before it keep theirs --}}
                            @php($from = $rate && $rate->effective_from->gte($period->startOfMonth()) ? $rate->effective_from : $period->startOfMonth())
                            @foreach ([['exfp_price', 'Ex-FP', '0.01', 'w-24'], ['trade_price', 'Trade price', '0.01', 'w-24'], ['cost_price', 'Cost', '0.01', 'w-24'],
                                      ['sales_tax_rate', 'Sales tax %', '0.01', 'w-20'], ['withholding_tax_rate', 'WHT %', '0.01', 'w-20'], ['incentive_rate', 'Incentive %', '0.01', 'w-20']] as [$name, $label, $step, $width])
                                <td class="r">
                                    <label for="{{ $f }}-{{ $name }}" class="sr-only">{{ $label }} of {{ $product->name }}</label>
                                    <input id="{{ $f }}-{{ $name }}" name="{{ $name }}" form="{{ $f }}" type="number" step="{{ $step }}" min="0" @if (str_ends_with($name, '_rate')) max="100" @endif value="{{ $rate?->{$name} }}" required class="field num min-h-9 py-1 text-right text-[13px] {{ $width }}">
                                </td>
                            @endforeach
                            <td class="r whitespace-nowrap">
                                <label for="{{ $f }}-bonus_buy" class="sr-only">Bonus scheme: buy, for {{ $product->name }}</label>
                                <input id="{{ $f }}-bonus_buy" name="bonus_buy" form="{{ $f }}" type="number" step="1" min="0" value="{{ $rate?->bonus_buy ?? 0 }}" required class="field num min-h-9 w-14 py-1 text-right text-[13px]">
                                <span class="text-muted">+</span>
                                <label for="{{ $f }}-bonus_free" class="sr-only">Bonus scheme: free, for {{ $product->name }}</label>
                                <input id="{{ $f }}-bonus_free" name="bonus_free" form="{{ $f }}" type="number" step="1" min="0" value="{{ $rate?->bonus_free ?? 0 }}" required class="field num min-h-9 w-14 py-1 text-right text-[13px]">
                            </td>
                            <td class="whitespace-nowrap text-[12px] text-muted">{{ $rate && $rate->effective_from->equalTo($from) ? 'from' : 'on save: from' }} {{ $from->format('j M Y') }}</td>
                        @elseif ($rate)
                            <td class="r">{{ fmt_num($rate->exfp_price, 2) }}</td>
                            <td class="r">{{ fmt_num($rate->trade_price, 2) }}</td>
                            <td class="r">{{ fmt_num($rate->cost_price, 2) }}</td>
                            <td class="r">{{ fmt_pct($rate->sales_tax_rate, 2) }}</td>
                            <td class="r">{{ fmt_pct($rate->withholding_tax_rate, 2) }}</td>
                            <td class="r">{{ fmt_pct($rate->incentive_rate, 2) }}</td>
                            <td class="r">{{ $rate->bonus_buy ? $rate->bonus_buy.' + '.$rate->bonus_free : 'None' }}</td>
                            <td class="whitespace-nowrap">{{ $rate->effective_from->format('j M Y') }}</td>
                        @else
                            <td colspan="8"><x-chip tone="bad">No rate set for this month</x-chip></td>
                        @endif
                        {{-- How the distributors spell this product: a count, the list on click --}}
                        @php($names = $product->aliases->pluck('name_in_file')->unique()->values())
                        <td>
                            @if ($names->isEmpty())
                                <span class="text-muted">–</span>
                            @else
                                <button type="button" popovertarget="names-{{ $product->id }}" class="link-btn -ml-2" aria-label="{{ $names->count() }} names in distributor files for {{ $product->name }}">{{ $names->count() }} {{ str('name')->plural($names->count()) }}</button>
                                <div id="names-{{ $product->id }}" popover class="m-auto w-[min(420px,calc(100vw-32px))] rounded-2xl border border-line bg-surface p-5 text-left shadow-lg backdrop:bg-ink/20">
                                    <div class="mb-3 flex items-start justify-between gap-3">
                                        <h3 class="m-0 text-[15px] font-bold">{{ $product->name }} in distributor files</h3>
                                        <button type="button" popovertarget="names-{{ $product->id }}" popovertargetaction="hide" class="btn btn-sm">Close</button>
                                    </div>
                                    <ul class="m-0 flex list-none flex-col gap-1.5 p-0 font-mono text-[13px]">
                                        @foreach ($names as $n)<li>{{ $n }}</li>@endforeach
                                    </ul>
                                    <p class="m-0 mt-3 text-[12px] text-muted">Linked once on the import review; later files are recognised automatically. Manage them under Distributors › Name matching.</p>
                                </div>
                            @endif
                        </td>
                        @if ($editRows)
                            <td class="whitespace-nowrap text-right">
                                <form id="{{ $f }}" method="post" action="{{ route('products.rates', ['product' => $product, 'period' => $period->format('Y-m')]) }}" data-ajax class="inline">
                                    @csrf
                                    <input type="hidden" name="effective_from" value="{{ $from->toDateString() }}">
                                    <button class="btn btn-sm" aria-label="Save rates for {{ $product->name }}">Save</button>
                                </form>
                            </td>
                        @elseif ($canEdit)
                            <td class="text-right"><a href="{{ request()->fullUrlWithQuery(['edit' => $product->id]) }}#rate-form" data-drawer="#rate-form" data-drawer-title="Rates for {{ $product->name }}" class="icon-btn" aria-label="Edit rates and taxes for {{ $product->name }}" title="Edit rates and taxes" data-row-target><x-icon name="pencil" /></a></td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $productsPage->links() }}
        <p class="text-[12px] text-muted">Sales tax and withholding tax are each worked out on the trade-price value of every sale line, at the rate in force for that month, and stored with the sale.</p>
    </section>

    @if ($canEdit && ($product = $products->firstWhere('id', $editing)))
        @php($rate = $product->rateOn($asOf))
        <section id="rate-form" class="card flex flex-col gap-4" aria-labelledby="r-h" data-drawer-source>
            <h2 id="r-h" class="card-title">New rates for {{ $product->name }}</h2>
            <form method="post" action="{{ route('products.rates', ['product' => $product, 'period' => $period->format('Y-m')]) }}" class="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
                @csrf
                @foreach ([
                    ['effective_from', 'Starts on', 'date', now()->startOfMonth()->toDateString()],
                    ['exfp_price', 'Ex-FP price', 'number', $rate?->exfp_price],
                    ['trade_price', 'Trade price', 'number', $rate?->trade_price],
                    ['cost_price', 'Cost price', 'number', $rate?->cost_price],
                    ['sales_tax_rate', 'Sales tax %', 'number', $rate?->sales_tax_rate],
                    ['withholding_tax_rate', 'Withholding tax %', 'number', $rate?->withholding_tax_rate],
                    ['incentive_rate', 'Incentive %', 'number', $rate?->incentive_rate],
                    ['bonus_buy', 'Bonus: buy', 'number', $rate?->bonus_buy],
                    ['bonus_free', 'Bonus: free', 'number', $rate?->bonus_free],
                ] as [$name, $label, $type, $value])
                    <div class="flex flex-col gap-1.5">
                        <label for="{{ $name }}" class="label">{{ $label }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" @if ($type === 'number') step="0.01" min="0" @endif value="{{ old($name, $value) }}" required class="field">
                    </div>
                @endforeach
                <div class="flex items-end gap-2">
                    <button class="btn btn-primary">Save rates</button>
                    <button type="button" class="btn" data-drawer-close>Cancel</button>
                </div>
            </form>
        </section>
    @endif
</x-layouts.app>
