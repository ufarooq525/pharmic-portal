@php
    $sum = fn ($k) => $rows->sum($k);
    $short = $rows->where('level', '!=', 'ok');
    $needsStock = request()->boolean('reorder');
    $shown = $needsStock ? $short : $rows;
    $stockPage = \App\Support\Paginate::collection($shown, 10, 'stock_page');
    $q = ['period' => $period->format('Y-m')];
    $levels = ['out' => ['Out of stock', 'bad'], 'low' => ['Reorder', 'warn'], 'ok' => ['OK', 'ok']];
@endphp
<x-layouts.app title="Inventory" description="Stock movement and closing stock for {{ $period->format('F Y') }}.">
    @include('sales::_inventory-header', ['tab' => 'stock', 'sub' => 'Check quantities for '.$period->format('F Y').'. Open a product to see how its stock changed.'])

    <div class="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3.5">
        <x-kpi label="Units left" :value="fmt_num($sum('closing'))" note="all products" />
        <x-kpi label="Value at cost" :value="fmt_rs($sum('value_cost'))" note="closing stock" />
        <x-kpi label="Ex-factory value" :value="fmt_rs($sum('value_exfp'))" note="closing stock" />
        <x-kpi label="Need reordering" :value="fmt_num($short->count())" note="low or out of stock" />
    </div>

    <section class="card stock-overview gap-4" aria-labelledby="inv-h">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="inv-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c5)"><x-icon name="warehouse" /></span>Stock by product</h2>
            <div class="flex flex-wrap items-center gap-2">
                @if ($canReceive || $canEditRates)
                    <a href="{{ request()->fullUrlWithQuery(['edit' => $editRows ? null : 1]) }}" class="btn btn-sm">{{ $editRows ? 'Done editing' : 'Edit in table' }}</a>
                @endif
                <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold">
                    <input type="checkbox" class="size-4 accent-[var(--sky-accent)]" data-stock-details> Show movements, values and taxes
                </label>
            </div>
        </div>
        <nav class="tabs self-start" aria-label="Stock levels">
            @foreach ([0 => 'All products', 1 => 'Low or out of stock'] as $key => $label)
                <a class="tab" href="{{ request()->fullUrlWithQuery(['reorder' => $key, 'stock_page' => null]) }}" @if ($needsStock === (bool) $key) aria-current="page" @endif>{{ $label }} ({{ $key ? $short->count() : $rows->count() }})</a>
            @endforeach
        </nav>
        @if ($editRows)
            <p class="m-0 text-[13px] text-muted">
                Correct a row and press its Save.
                @if ($canReceive) Starting stock is the stock you started with{{ ($first = $starting->min('moved_on')) ? ' on '.$first->format('j M Y') : '' }}; every month’s opening and closing is worked out from it. To add stock that arrived later, use Receive stock. @endif
            </p>
        @endif
        @if ($shown->isEmpty())
            <x-empty>{{ $needsStock ? 'No products need reordering.' : 'No products found.' }}</x-empty>
        @else
            <div class="table-wrap">
                <table class="data stock-list" @if ($editRows && $canReceive) data-edit-start @endif>
                    <thead>
                    <tr>
                        <th scope="col">Product</th><th scope="col" class="r">{{ $editRows && $canReceive ? 'Starting stock' : 'Opening' }}</th><th scope="col" class="r">Received</th><th scope="col" class="r" title="Units sold before returns">Sold before returns</th><th scope="col" class="r">Bonus</th>
                        <th scope="col" class="r">Returns</th><th scope="col" class="r">Units left</th><th scope="col" class="r">Value at cost</th><th scope="col" class="r">Ex-factory value</th>
                        <th scope="col" class="r">Sales tax</th><th scope="col" class="r">Withholding tax</th><th scope="col" class="r">Estimated supply</th><th scope="col">Status</th>
                        <th scope="col" class="sticky-end"><span class="sr-only">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($stockPage as $r)
                        <tr>
                            @php($f = 'product-'.$r['id'])
                            @if ($editRows && $canEditRates)
                                <td class="min-w-[220px]">
                                    <div class="flex gap-1.5">
                                        <label for="{{ $f }}-name" class="sr-only">Name of {{ $r['name'] }}</label>
                                        <input id="{{ $f }}-name" name="name" form="{{ $f }}" type="text" value="{{ $r['name'] }}" required maxlength="255" class="field min-h-9 min-w-40 flex-1 py-1 text-[13px]">
                                        <label for="{{ $f }}-code" class="sr-only">Code of {{ $r['name'] }}</label>
                                        <input id="{{ $f }}-code" name="code" form="{{ $f }}" type="text" value="{{ $r['code'] }}" required maxlength="10" class="field min-h-9 w-20 py-1 text-[13px]">
                                    </div>
                                </td>
                            @else
                                <td class="font-bold">{{ $r['name'] }}</td>
                            @endif
                            @if ($editRows && $canReceive)
                                <td class="r">
                                    <label for="{{ $f }}-opening" class="sr-only">Starting stock of {{ $r['name'] }}</label>
                                    <input id="{{ $f }}-opening" name="opening" form="{{ $f }}" type="number" step="0.01" min="0" value="{{ (float) ($starting[$r['id']]->units ?? 0) }}" required class="field num min-h-9 w-24 py-1 text-right text-[13px]">
                                </td>
                            @else
                                <td class="r">{{ fmt_num($r['opening']) }}</td>
                            @endif
                            <td class="r">{{ fmt_num($r['purchases']) }}</td>
                            <td class="r">{{ fmt_num($r['sold']) }}</td>
                            <td class="r">{{ fmt_num($r['bonus']) }}</td>
                            <td class="r">{{ fmt_num($r['returned']) }}</td>
                            <td class="r font-extrabold">{{ fmt_num($r['closing']) }}</td>
                            <td class="r">{{ fmt_num($r['value_cost']) }}</td>
                            <td class="r">{{ fmt_num($r['value_exfp']) }}</td>
                            <td class="r"><span class="block">{{ $r['sales_tax_rate'] !== null ? fmt_pct($r['sales_tax_rate']) : '–' }}</span><span class="text-[12px] text-muted">{{ fmt_num($r['sales_tax']) }}</span></td>
                            <td class="r">
                                <span class="block">{{ $r['withholding_tax_rate'] !== null ? fmt_pct($r['withholding_tax_rate']) : '–' }}</span><span class="text-[12px] text-muted">{{ fmt_num($r['withholding_tax']) }}</span>
                            </td>
                            <td class="r">{{ $r['cover'] !== null ? fmt_num($r['cover'], 1).' mo' : '–' }}</td>
                            <td><x-chip :tone="$levels[$r['level']][1]">{{ $levels[$r['level']][0] }}</x-chip></td>
                            <td class="sticky-end whitespace-nowrap text-right">
                                {{-- Row click opens the stock card; the pencil opens the rate form. Both in the drawer. --}}
                                @if ($editRows)
                                    <form id="{{ $f }}" method="post" action="{{ route('inventory.products.update', [$r['id']] + $q) }}" data-ajax class="inline">
                                        @csrf @method('put')
                                        <button class="btn btn-sm" aria-label="Save {{ $r['name'] }}">Save</button>
                                    </form>
                                @endif
                                <a href="{{ route('inventory.card', [$r['id']] + $q) }}" data-drawer="#stock-card" data-drawer-title="Stock card · {{ $r['name'] }}" class="icon-btn" aria-label="Stock card for {{ $r['name'] }}" title="Stock card" data-row-target><x-icon name="eye" /></a>
                                @if ($canEditRates)
                                    <a href="{{ route('products.index', $q + ['edit' => $r['id']]) }}#rate-form" data-drawer="#rate-form" data-drawer-title="Rates for {{ $r['name'] }}" class="icon-btn" aria-label="Edit rates and taxes for {{ $r['name'] }}" title="Edit rates and taxes"><x-icon name="pencil" /></a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr>
                        <td>Total across pages</td><td class="r">{{ $editRows && $canReceive ? '' : fmt_num($shown->sum('opening')) }}</td><td class="r">{{ fmt_num($shown->sum('purchases')) }}</td><td class="r">{{ fmt_num($shown->sum('sold')) }}</td><td class="r">{{ fmt_num($shown->sum('bonus')) }}</td>
                        <td class="r">{{ fmt_num($shown->sum('returned')) }}</td><td class="r">{{ fmt_num($shown->sum('closing')) }}</td><td class="r">{{ fmt_num($shown->sum('value_cost')) }}</td>
                        <td class="r">{{ fmt_num($shown->sum('value_exfp')) }}</td><td class="r">{{ fmt_num($shown->sum('sales_tax')) }}</td><td class="r">{{ fmt_num($shown->sum('withholding_tax')) }}</td><td></td><td></td><td class="sticky-end"></td>
                    </tr>
                    </tfoot>
                </table>
            </div>
            {{ $stockPage->links() }}
            <p class="m-0 text-xs text-muted">Estimated supply is based on the past three months. Open a product to see its stock history.</p>
        @endif
    </section>

    @if ($canReceive)
        <section id="receive" class="card scroll-mt-4" aria-labelledby="rcv-h" data-drawer-source>
            <h2 id="rcv-h" class="card-title">Receive stock</h2>
            <form method="post" action="{{ route('inventory.receipts.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
                    <x-transaction-date id="r-date" name="received_on" label="Date received" :period="$period" />
                </div>
                <details class="fold" @if (old('supplier') || old('reference') || old('note')) open @endif>
                    <summary>Supplier, delivery number or note (optional)</summary>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label for="r-ref" class="label">Invoice or delivery number</label>
                            <input id="r-ref" name="reference" maxlength="100" value="{{ old('reference') }}" class="field">
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="r-sup" class="label">Supplier</label>
                            <input id="r-sup" name="supplier" maxlength="150" value="{{ old('supplier') }}" class="field">
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="r-note" class="label">Note</label>
                            <input id="r-note" name="note" maxlength="255" value="{{ old('note') }}" class="field">
                        </div>
                    </div>
                </details>
                <div class="flex flex-wrap gap-4 font-bold" data-receipt-mode>
                    <label><input type="radio" name="entry" value="manual" checked> Enter products</label>
                    <label><input type="radio" name="entry" value="csv"> Upload CSV</label>
                </div>
                <fieldset data-receipt-file class="m-0 flex min-w-0 flex-wrap items-center gap-3 rounded-2xl border-0 bg-sunk p-3">
                    <label for="r-file" class="font-bold">Upload a stock file (CSV)</label>
                    <input id="r-file" name="file" type="file" accept=".csv,text/csv" class="text-[13px] file:mr-3 file:rounded-[10px] file:border-0 file:bg-seg file:px-3 file:py-2 file:font-bold file:text-ink">
                    <a href="{{ route('inventory.receipts.template') }}" class="text-[13px]">Download the template</a>
                    <span class="w-full text-[12px] text-muted">Columns: product (code or name), units, unit_cost. Save an Excel sheet as CSV to upload it. Only the uploaded file will be used.</span>
                </fieldset>
                <fieldset data-receipt-lines class="m-0 flex min-w-0 flex-col gap-2 border-0 p-0">
                    <legend class="mb-2 font-bold">Products delivered</legend>
                    <div data-stock-rows class="grid gap-3">
                        @foreach (array_values(old('lines') ?: [[]]) as $i => $line)
                            @include('sales::_receipt-line')
                        @endforeach
                    </div>
                    <template data-stock-template>@include('sales::_receipt-line', ['i' => '__i__', 'line' => []])</template>
                    <button class="btn btn-sm self-start" type="button" data-add-row="[data-stock-rows]" data-template="[data-stock-template]">+ Add another product</button>
                </fieldset>
                <div><button class="btn btn-primary" data-busy-label="Posting…">Save delivery</button></div>
            </form>
        </section>
    @endif

</x-layouts.app>
