@php
    $asOf = $period->endOfMonth();
@endphp
<x-layouts.app title="Inventory · Products & prices" description="Products with their prices, sales tax and withholding tax rates.">
    @include('sales::_inventory-header', ['tab' => 'products', 'sub' => 'Review prices and profit per pack. Changes apply from the date you choose.'])
    @if (request()->filled('focus'))
        <a class="workspace-link" href="{{ route('products.index') }}">All products</a>
    @endif

    @if ($canEdit)
        {{-- New product: name, code, first prices and taxes from a date, and optional starting stock --}}
        <section id="add-product" class="card" aria-labelledby="ap-h" @unless (old('_form') === 'add-product') data-drawer-source @endunless>
            <h2 id="ap-h" class="card-title">Add product</h2>
            <form method="post" action="{{ route('products.store', ['period' => $period->format('Y-m')]) }}" class="grid gap-4 sm:grid-cols-2">
                @csrf
                <input type="hidden" name="_form" value="add-product">
                <div class="flex flex-col gap-1.5 sm:col-span-2">
                    <label for="ap-name" class="label">Product name</label>
                    <input id="ap-name" name="name" required maxlength="255" class="field" value="{{ old('name') }}" placeholder="e.g. Gynofol Tab" @error('name') aria-invalid="true" aria-describedby="ap-name-error" @enderror>
                    @error('name')<p id="ap-name-error" class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="ap-code" class="label">Code</label>
                    <input id="ap-code" name="code" required maxlength="10" class="field uppercase" value="{{ old('code') }}" placeholder="e.g. GYN" @error('code') aria-invalid="true" aria-describedby="ap-code-error" @enderror>
                    @error('code')<p id="ap-code-error" class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="ap-from" class="label">Prices start on</label>
                    <input id="ap-from" name="effective_from" type="date" required class="field" value="{{ old('effective_from', $period->startOfMonth()->toDateString()) }}">
                </div>
                @foreach ([['trade_price', 'Trade price (DP)', '0.01'], ['cost_price', 'Cost price', '0.01'], ['exfp_price', 'Ex-FP price', '0.01'], ['pack_incentive', 'Incentive per pack (Rs)', '0.01'],
                          ['sales_tax_rate', 'Sales tax %', '0.01'], ['withholding_tax_rate', 'WHT %', '0.01'], ['incentive_rate', 'Payroll incentive %', '0.01']] as [$name, $label, $step])
                    <div class="flex flex-col gap-1.5">
                        <label for="ap-{{ $name }}" class="label">{{ $label }}</label>
                        <input id="ap-{{ $name }}" name="{{ $name }}" type="number" min="0" step="{{ $step }}" @if (str_ends_with($name, '_rate')) max="100" @endif @required($name !== 'pack_incentive') @if ($name === 'pack_incentive') placeholder="Default · Rs {{ $packDefault }}" @endif inputmode="decimal" class="field num" value="{{ old($name, str_ends_with($name, '_rate') ? 0 : '') }}" @error($name) aria-invalid="true" @enderror>
                        @if ($name === 'trade_price')<small>Profit per pack <output data-pack-profit>—</output></small>@endif
                        @error($name)<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div class="flex flex-col gap-1.5">
                    <span class="label" id="ap-bonus">Bonus scheme</span>
                    <div class="flex items-center gap-2" aria-labelledby="ap-bonus">
                        <input name="bonus_buy" type="number" min="0" max="1000" step="1" required class="field num w-20" value="{{ old('bonus_buy', 10) }}" aria-label="Buy">
                        <span class="text-muted">+</span>
                        <input name="bonus_free" type="number" min="0" max="1000" step="1" required class="field num w-20" value="{{ old('bonus_free', 2) }}" aria-label="Free">
                    </div>
                    <span class="text-[13px] text-muted">Buy + free, e.g. 10 + 2. Put 0 + 0 for none.</span>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="ap-opening" class="label">Starting stock (optional)</label>
                    <input id="ap-opening" name="opening" type="number" min="0" step="1" inputmode="numeric" class="field num" value="{{ old('opening') }}" placeholder="0" @error('opening') aria-invalid="true" @enderror>
                    <span class="text-[13px] text-muted">Units in the warehouse on go-live day, like the other products.</span>
                    @error('opening')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="flex gap-2 sm:col-span-2"><button class="btn btn-primary" data-busy-label="Adding…">Add product</button><button type="button" class="btn" data-drawer-close>Cancel</button></div>
            </form>
        </section>
    @endif

    <section class="card flex flex-col gap-4" aria-labelledby="p-h">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="p-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c3)"><x-icon name="pill" /></span>Products, prices and taxes for {{ $period->format('F Y') }}</h2>
            @if ($canEdit)
                <div class="flex flex-wrap gap-2">
                    <a href="{{ request()->fullUrlWithQuery(['edit_rows' => $editRows ? null : 1, 'edit' => null]) }}" class="btn btn-sm">{{ $editRows ? 'Done editing' : 'Edit in table' }}</a>
                    <a href="#add-product" data-drawer="#add-product" class="btn btn-primary btn-sm"><x-icon name="plus" :size="15" /> Add product</a>
                </div>
            @endif
        </div>
        <p class="m-0 text-[13px] text-muted">
            Trade price (DP) is the distribution price. Gross profit per pack is trade price less cost, as on the profit reports. All prices are in rupees and apply from their start date.
            @if ($editRows) A row saved here applies from the date in its “From” column ({{ $period->startOfMonth()->format('j M Y') }}, or the day a rate starting later this month begins); to start a rate on another day, use the pencil. @endif
        </p>
        <div class="rounded-xl border border-line bg-sunk p-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <b>Default incentive · {{ fmt_rs($packDefault, 2) }} per pack</b>
                <p class="m-0 text-sm text-muted">Leave a product’s pack rate blank to use this amount. Payroll still uses the percentage of Ex-FP.</p>
            </div>
            @if ($canEdit)
                <details>
                    <summary class="link-btn">Change default</summary>
                    <form method="post" action="{{ route('products.pack-default') }}" class="flex flex-wrap items-end gap-3 pt-2">
                        @csrf
                        <label class="label">Starts on<input name="effective_from" type="date" class="field" value="{{ $asOf->startOfMonth()->toDateString() }}" required></label>
                        <label class="label">Rs per pack<input name="amount" type="number" min="0" step="0.01" class="field" value="{{ $packDefault }}" required></label>
                        <button class="btn btn-primary">Save default</button>
                    </form>
                </details>
            @endif
        </div>
        <div class="table-wrap">
            <table class="data sm:[&_th]:px-1.5 sm:[&_td]:px-1.5" data-cards="1 2 3 4 5 8 12">
                <thead>
                <tr>
                    <th scope="col">Product</th><th scope="col" class="r">Trade price (DP)</th><th scope="col" class="r">Cost price</th><th scope="col" class="r">Ex-FP</th><th scope="col" class="r">Profit / pack</th>
                    <th scope="col" class="r">Sales tax</th><th scope="col" class="r">WHT</th><th scope="col" class="r">Incentive / pack</th><th scope="col" class="r" title="Boxes a rep sells in a month to earn the target amount">Rep target / month</th><th scope="col" class="r">Bonus scheme</th>
                    <th scope="col">From</th>@if ($canEdit)<th scope="col" class="sticky-end"><span class="sr-only">Change</span></th>@endif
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
                            @foreach ([['trade_price', 'Trade price (DP)', '0.01', 'w-24'], ['cost_price', 'Cost', '0.01', 'w-24'], ['exfp_price', 'Ex-FP', '0.01', 'w-24'],
                                      ['sales_tax_rate', 'Sales tax %', '0.01', 'w-20'], ['withholding_tax_rate', 'WHT %', '0.01', 'w-20'], ['incentive_rate', 'Incentive %', '0.01', 'w-20']] as [$name, $label, $step, $width])
                                <td class="r">
                                    @if ($name === 'incentive_rate')<small class="block">Payroll %</small>@endif
                                    <label for="{{ $f }}-{{ $name }}" class="sr-only">{{ $label }} of {{ $product->name }}</label>
                                    <input id="{{ $f }}-{{ $name }}" name="{{ $name }}" form="{{ $f }}" type="number" step="{{ $step }}" min="0" @if (str_ends_with($name, '_rate')) max="100" @endif value="{{ $rate?->{$name} }}" required class="field num min-h-9 py-1 text-right text-[13px] {{ $width }}">
                                    @if ($name === 'incentive_rate')
                                        <small class="block">Rs per pack</small>
                                        <input aria-label="Incentive per pack for {{ $product->name }}" name="pack_incentive" form="{{ $f }}" type="number" min="0" step="0.01" value="{{ $rate?->pack_incentive }}" placeholder="Rs {{ $packDefault }}" class="field num mt-1 w-24 text-right">
                                    @endif
                                </td>
                                @if ($name === 'exfp_price')
                                    <td class="r font-bold"><output data-pack-profit form="{{ $f }}">{{ $rate?->profitPerPack() === null ? '—' : fmt_num($rate->profitPerPack(), 2) }}</output></td>
                                @endif
                            @endforeach
                            <td class="r text-[13px]">@include('catalog::_target', ['rate' => $rate])<small class="block text-muted">Kept on save</small></td>
                            <td class="r whitespace-nowrap">
                                <label for="{{ $f }}-bonus_buy" class="sr-only">Bonus scheme: buy, for {{ $product->name }}</label>
                                <input id="{{ $f }}-bonus_buy" name="bonus_buy" form="{{ $f }}" type="number" step="1" min="0" value="{{ $rate?->bonus_buy ?? 0 }}" required class="field num min-h-9 w-14 py-1 text-right text-[13px]">
                                <span class="text-muted">+</span>
                                <label for="{{ $f }}-bonus_free" class="sr-only">Bonus scheme: free, for {{ $product->name }}</label>
                                <input id="{{ $f }}-bonus_free" name="bonus_free" form="{{ $f }}" type="number" step="1" min="0" value="{{ $rate?->bonus_free ?? 0 }}" required class="field num min-h-9 w-14 py-1 text-right text-[13px]">
                            </td>
                            <td class="whitespace-nowrap text-[13px] text-muted">{{ $rate && $rate->effective_from->equalTo($from) ? 'from' : 'on save: from' }} {{ $from->format('j M Y') }}</td>
                        @elseif ($rate)
                            <td class="r">{{ fmt_num($rate->trade_price, 2) }}</td>
                            <td class="r">{{ fmt_num($rate->cost_price, 2) }}</td>
                            <td class="r">{{ fmt_num($rate->exfp_price, 2) }}</td>
                            <td @class(['r font-bold', 'text-bad' => $rate->profitPerPack() < 0])>{{ $rate->profitPerPack() === null ? 'Review prices' : fmt_num($rate->profitPerPack(), 2) }}</td>
                            <td class="r">{{ fmt_pct($rate->sales_tax_rate, 2) }}</td>
                            <td class="r">{{ fmt_pct($rate->withholding_tax_rate, 2) }}</td>
                            <td class="r">
                                <b>{{ fmt_rs($rate->pack_incentive ?? $packDefault, 2) }}</b>
                                <small class="block text-muted">{{ $rate->pack_incentive === null ? 'Default' : 'Custom' }}</small>
                                <small class="block text-muted">{{ fmt_pct($rate->incentive_rate, 2) }} of Ex-FP</small>
                                <small class="block text-muted">Salesman {{ $rate->salesman_per_pack === null ? 'none' : fmt_rs($rate->salesman_per_pack, 2) }}</small>
                            </td>
                            <td class="r">@include('catalog::_target', ['rate' => $rate])</td>
                            <td class="r">{{ $rate->bonus_buy ? $rate->bonus_buy.' + '.$rate->bonus_free : 'None' }}</td>
                            <td class="whitespace-nowrap">{{ $rate->effective_from->format('j M Y') }}</td>
                        @else
                            <td colspan="10"><x-chip tone="bad">No rate set for this month</x-chip></td>
                        @endif
                        @if ($editRows)
                            <td class="sticky-end whitespace-nowrap text-right">
                                <form id="{{ $f }}" method="post" action="{{ route('products.rates', ['product' => $product, 'period' => $period->format('Y-m')]) }}" data-ajax class="inline">
                                    @csrf
                                    <input type="hidden" name="effective_from" value="{{ $from->toDateString() }}">
                                    <button class="btn btn-sm" aria-label="Save rates for {{ $product->name }}">Save</button>
                                </form>
                            </td>
                        @elseif ($canEdit)
                            <td class="sticky-end text-right"><a href="{{ request()->fullUrlWithQuery(['edit' => $product->id]) }}#rate-form" data-drawer="#rate-form" data-drawer-title="Rates for {{ $product->name }}" class="icon-btn" aria-label="Edit rates and taxes for {{ $product->name }}" title="Edit rates and taxes" data-row-target><x-icon name="pencil" /></a></td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $productsPage->links() }}
        <p class="text-[13px] text-muted">Sales tax and withholding tax are each worked out on the trade-price value of every sale line, at the rate in force for that month, and stored with the sale.</p>
    </section>

    @if ($canEdit && ($product = $products->firstWhere('id', $editing)))
        @php($rate = $product->rateOn($asOf))
        <section id="rate-form" class="card flex flex-col gap-4" aria-labelledby="r-h" data-drawer-source>
            <h2 id="r-h" class="card-title">New rates for {{ $product->name }}</h2>
            <form method="post" action="{{ route('products.rates', ['product' => $product, 'period' => $period->format('Y-m')]) }}" class="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
                @csrf
                @foreach ([
                    ['effective_from', 'Starts on', 'date', $rate && $rate->effective_from->isSameMonth($period) ? $rate->effective_from->toDateString() : $period->toDateString()],
                    ['trade_price', 'Trade price (DP)', 'number', $rate?->trade_price],
                    ['cost_price', 'Cost price', 'number', $rate?->cost_price],
                    ['exfp_price', 'Ex-FP price', 'number', $rate?->exfp_price],
                    ['pack_incentive', 'Incentive per pack (Rs)', 'number', $rate?->pack_incentive],
                    ['salesman_per_pack', 'Salesman per pack (Rs)', 'number', $rate?->salesman_per_pack],
                    ['sales_tax_rate', 'Sales tax %', 'number', $rate?->sales_tax_rate],
                    ['withholding_tax_rate', 'Withholding tax %', 'number', $rate?->withholding_tax_rate],
                    ['incentive_rate', 'Payroll incentive %', 'number', $rate?->incentive_rate],
                    ['target_packs', 'Rep target: boxes a month', 'number', $rate?->target_packs],
                    ['target_amount', 'Rep target amount (Rs)', 'number', $rate?->target_amount],
                    ['bonus_buy', 'Bonus: buy', 'number', $rate?->bonus_buy],
                    ['bonus_free', 'Bonus: free', 'number', $rate?->bonus_free],
                ] as [$name, $label, $type, $value])
                    <div class="flex flex-col gap-1.5">
                        <label for="{{ $name }}" class="label">{{ $label }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" @if ($type === 'number') step="{{ $name === 'target_packs' ? 1 : 0.01 }}" min="0" @endif value="{{ old($name, $value) }}" @required(! in_array($name, ['pack_incentive', 'salesman_per_pack', 'target_packs', 'target_amount'], true)) class="field">
                        @if ($name === 'pack_incentive')<small>Blank uses the default. Zero means no incentive.</small>@endif
                        @if ($name === 'salesman_per_pack')<small>Blank means salesmen earn nothing on it.</small>@endif
                        @if ($name === 'target_packs')<small>A rep who sells this many boxes in a month earns the amount once. Leave both blank for no target.</small>@endif
                        @if ($name === 'trade_price')<small>Profit per pack <output data-pack-profit>{{ $rate?->profitPerPack() === null ? '—' : fmt_rs($rate->profitPerPack(), 2) }}</output></small>@endif
                    </div>
                @endforeach
                <div class="flex items-end gap-2 sm:col-span-2">
                    <button class="btn btn-primary">Save rates</button>
                    <button type="button" class="btn" data-drawer-close>Cancel</button>
                </div>
            </form>
        </section>
    @endif
</x-layouts.app>
