@php
    $sum = fn ($k) => $rows->sum($k);
    $short = $rows->where('level', '!=', 'ok');
    $needsStock = request()->boolean('reorder');
    $shown = $needsStock ? $short : $rows;
    $term = trim(mb_substr((string) request()->string('stock_search'), 0, 100));
    if ($term !== '') {
        $shown = $shown->filter(fn ($row) => mb_stripos($row['name'], $term) !== false || mb_stripos($row['code'], $term) !== false);
    }
    $stockPage = \App\Support\Paginate::collection($shown, 50, 'stock_page');
    $q = ['period' => $period->format('Y-m')];
    $levels = ['out' => ['Out of stock', 'bad'], 'low' => ['Reorder', 'warn'], 'ok' => ['OK', 'ok']];
@endphp
<x-layouts.app title="Inventory" description="Stock movement and closing stock for {{ $period->format('F Y') }}.">
    @include('sales::_inventory-header', ['tab' => 'stock', 'sub' => $period->format('F Y').' · Open a product’s stock card to see its movements. Totals include all products.'])

    <div class="grid grid-cols-2 gap-3 max-[359px]:grid-cols-1 lg:grid-cols-4">
        <x-kpi label="Closing units" :value="fmt_num($sum('closing'))" note="all products" />
        <x-kpi label="Stock value at cost" :value="fmt_rs($sum('value_cost'))" note="closing stock" />
        <x-kpi label="Value at Ex-FP" :value="fmt_rs($sum('value_exfp'))" note="closing stock" />
        <x-kpi label="Need reordering" :value="fmt_num($rows->where('level', '!=', 'ok')->count())" note="under 1.5 months of cover" />
    </div>

    <section class="card stock-overview gap-4" aria-labelledby="inv-h">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="inv-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c5)"><x-icon name="warehouse" /></span>Stock by product</h2>
            @if ($canReceive || $canEditRates)
                <a href="{{ request()->fullUrlWithQuery(['edit' => $editRows ? null : 1]) }}" class="btn btn-sm">{{ $editRows ? 'Done' : 'Edit stock' }}</a>
            @endif
        </div>
        <form method="get" action="{{ route('inventory.index') }}" class="flex flex-wrap items-end gap-2 no-print" aria-label="Find stock">
            <input type="hidden" name="period" value="{{ $q['period'] }}">
            @if ($editRows)<input type="hidden" name="edit" value="1">@endif
            @if ($needsStock)<input type="hidden" name="reorder" value="1">@endif
            @if (request()->filled('stock_per_page'))<input type="hidden" name="stock_per_page" value="{{ request()->integer('stock_per_page') }}">@endif
            <label class="grid min-w-0 flex-1 gap-1 max-sm:basis-full">Product name or code
                <input class="field w-full" id="stock-search" type="{{ $editRows ? 'text' : 'search' }}" name="stock_search" value="{{ $term }}" maxlength="100" placeholder="Search products" enterkeyhint="search">
            </label>
            <button class="btn btn-primary">Search</button>
            @if ($term !== '')
                <a class="btn" href="{{ request()->fullUrlWithoutQuery(['stock_search', 'stock_page']) }}">Clear search</a>
            @endif
        </form>
        <nav class="tabs max-w-full self-start" aria-label="Stock levels">
            @foreach ([0 => 'All products', 1 => 'Low or out of stock'] as $key => $label)
                <a class="tab" href="{{ request()->fullUrlWithQuery(['reorder' => $key, 'stock_page' => null]) }}" @if ($needsStock === (bool) $key) aria-current="page" @endif>{{ $label }} ({{ $key ? $short->count() : $rows->count() }})</a>
            @endforeach
        </nav>
        @if ($term !== '')
            <p class="m-0 text-sm text-muted" role="status">{{ $shown->count() }} {{ str('match')->plural($shown->count()) }} for “{{ $term }}” · Totals include all products</p>
        @endif
        @if ($editRows)
            <p class="m-0 text-[13px] text-muted">
                Correct a row and press its Save.
                @if ($canReceive)
                    Change Opening, In, Out or Closing for {{ $period->format('F Y') }}: each change is saved as a correction for the difference and shows on the product’s stock card and in the activity log.
                    Opening changes the starting stock{{ ($first = $starting->min('moved_on')) ? ' in '.$first->format('F Y') : '' }}, later it corrects {{ $period->subMonth()->format('F') }}’s closing.
                    In and Out are dated {{ $period->endOfMonth()->min(today())->format('j M Y') }}. Closing is a physical count and is applied last, so the closing ends at the number you enter.
                    For deliveries, use Receive stock.
                    @if ($ownerEditsClosed && ($previousClosed || $periodClosed))
                        <span class="font-semibold">{{ ($periodClosed ? $period : $period->subMonth())->format('F Y') }} is closed. As the Owner you can still change it here: type a reason next to Save. The change, its reason and the old and new figures go in the activity log and on the stock card.</span>
                    @elseif ($previousClosed)<span id="opening-locked" class="font-semibold">{{ $period->subMonth()->format('F Y') }} is closed, so Opening can’t change here: enter a physical count in Closing, or reopen {{ $period->subMonth()->format('F') }} on the Closing checklist.</span>@endif
                @endif
            </p>
            @if ($canReceive)
                @php $prev = $period->subMonth(); @endphp
                <details class="rounded-2xl border border-line px-4 py-3 text-[13px]">
                    <summary class="cursor-pointer font-semibold">How to correct stock</summary>
                    <ol class="m-0 mt-2 flex list-decimal flex-col gap-1.5 pl-5 text-muted">
                        <li><b class="text-ink">This month’s stock:</b> change In, Out or Closing (count) and press the row’s Save. Every change shows on the product’s stock card (eye icon), so nothing is lost.</li>
                        <li><b class="text-ink">Counted the stock?</b> Type the real number in Closing (count) and Save: the closing ends at that number.</li>
                        <li><b class="text-ink">Opening is grey?</b> This month’s opening is last month’s closing, and a closed month is locked. Usually a count in Closing is enough.</li>
                        @if ($ownerEditsClosed)
                            <li><b class="text-ink">A closed month?</b> As the Owner you can change it without reopening: type a reason next to Save. The old and new figures and the reason go in the activity log and on the stock card.</li>
                        @endif
                        @can('months.close')
                            <li><b class="text-ink">Last month’s closing really wrong?</b> Open the <a href="{{ route('workspace.close', ['period' => $prev->format('Y-m')]) }}">Closing checklist for {{ $prev->format('F Y') }}</a> and press Reopen. Come back to Inventory for {{ $period->format('F Y') }}, fix Opening and Save. Then close {{ $prev->format('F') }} again straight away: while it is open, its figures and payroll can change.</li>
                        @endcan
                    </ol>
                    <p class="m-0 mt-2 text-muted">The month chosen at the top applies to every page: check it before you start.</p>
                </details>
            @endif
        @endif
        <div class="table-wrap">
            <table class="data" data-cards="1 5 9 10">
                <thead>
                <tr>
                    <th scope="col">Product</th><th scope="col" class="r">Opening</th>
                    <th scope="col" class="r" title="Stock received + return invoices">In</th><th scope="col" class="r" title="Invoiced units + bonus + Transfer out">Out</th>
                    <th scope="col" class="r">{{ $editRows && $canReceive ? 'Closing (count)' : 'Closing' }}</th><th scope="col" class="r">Value at cost</th><th scope="col" class="r" title="Closing stock × Ex-FP price">Value at Ex-FP</th><th scope="col" class="r">Lasts</th><th scope="col">Status</th>
                    <th scope="col" class="sticky-end"><span class="sr-only">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($stockPage as $r)
                    <tr @unless ($editRows) title="Open the stock card: every movement of {{ $r['name'] }}" @endunless>
                        @php $f = 'product-'.$r['id']; @endphp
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
                            <td class="font-bold"><span class="row-name">{{ $r['name'] }}</span>
                                @if ($first = $batches[$r['id']][0] ?? null)
                                    @if ($first['expiry'])
                                        <span class="block text-[12px] font-normal {{ match (\App\Modules\Sales\Repositories\StockBatches::status($first['expiry'])) { 'expired' => 'text-bad', 'soon' => 'text-warn', default => 'text-muted' } }}">Earliest expiry {{ \Carbon\CarbonImmutable::parse($first['expiry'])->format('d-m-Y') }} · batch {{ $first['batch'] }}</span>
                                    @endif
                                @endif
                            </td>
                        @endif
                        @if ($editRows && $canReceive)
                            <td class="r">
                                {{-- Outside its starting month the opening is last month's closing: locked once that month is closed. --}}
                                @php $openingLocked = ! $ownerEditsClosed && $previousClosed && isset($starting[$r['id']]) && ! $starting[$r['id']]->moved_on->isSameMonth($period); @endphp
                                <label for="{{ $f }}-opening" class="sr-only">Opening stock of {{ $r['name'] }} in {{ $period->format('F Y') }}</label>
                                <input id="{{ $f }}-opening" name="opening" form="{{ $f }}" type="number" inputmode="decimal" step="0.01" min="0" value="{{ (float) $r['opening'] }}" required
                                    @if ($openingLocked) readonly title="{{ $period->subMonth()->format('F Y') }} is closed, so its closing (this opening) can’t change. Enter a count in Closing instead." aria-describedby="opening-locked" @endif
                                    class="field num min-h-9 w-24 py-1 text-right text-[13px] {{ $openingLocked ? 'opacity-60' : '' }}">
                                <input type="hidden" name="opening_was" form="{{ $f }}" value="{{ (float) $r['opening'] }}">
                            </td>
                            @foreach (['in' => ['stock_in', 'Stock in'], 'out' => ['stock_out', 'Stock out']] as $field => [$key, $label])
                                <td class="r">
                                    <label for="{{ $f }}-{{ $field }}" class="sr-only">{{ $label }} of {{ $r['name'] }} in {{ $period->format('F Y') }}</label>
                                    <input id="{{ $f }}-{{ $field }}" name="{{ $field }}" form="{{ $f }}" type="number" inputmode="decimal" step="0.01" min="0" value="{{ (float) $r[$key] }}" required class="field num min-h-9 w-24 py-1 text-right text-[13px]">
                                    <input type="hidden" name="{{ $field }}_was" form="{{ $f }}" value="{{ (float) $r[$key] }}">
                                </td>
                            @endforeach
                        @else
                            <td class="r">{{ fmt_num($r['opening']) }}</td>
                            <td class="r" title="Received {{ fmt_num($r['purchases']) }} · returned {{ fmt_num($r['returned']) }}">{{ fmt_num($r['stock_in']) }}</td>
                            <td class="r" title="Invoiced {{ fmt_num($r['sold']) }} + bonus {{ fmt_num($r['bonus']) }} · transferred out {{ fmt_num($r['transferred']) }}">{{ fmt_num($r['stock_out']) }}</td>
                        @endif
                        @if ($editRows && $canReceive)
                            {{-- A counted closing different from this one records the difference as a stock count adjustment. --}}
                            <td class="r">
                                <label for="{{ $f }}-closing" class="sr-only">Counted closing stock of {{ $r['name'] }}</label>
                                <input id="{{ $f }}-closing" name="closing" form="{{ $f }}" type="number" inputmode="decimal" step="0.01" min="0" value="{{ (float) $r['closing'] }}" required class="field num min-h-9 w-24 py-1 text-right text-[13px] font-extrabold">
                                <input type="hidden" name="closing_was" form="{{ $f }}" value="{{ (float) $r['closing'] }}">
                            </td>
                        @else
                            <td class="r font-extrabold">{{ fmt_num($r['closing']) }}</td>
                        @endif
                        <td class="r">{{ fmt_num($r['value_cost']) }}</td>
                        <td class="r">{{ fmt_num($r['value_exfp']) }}</td>
                        <td class="r">{{ $r['cover'] !== null ? fmt_num($r['cover'], 1).' mo' : '–' }}</td>
                        <td><x-chip :tone="$levels[$r['level']][1]">{{ $levels[$r['level']][0] }}</x-chip></td>
                        <td class="sticky-end whitespace-nowrap text-right">
                            {{-- Row click opens the stock card (every movement) in the drawer. --}}
                            @if ($editRows)
                                <form id="{{ $f }}" method="post" action="{{ route('inventory.products.update', [$r['id']] + $q) }}" data-ajax class="inline">
                                    @csrf @method('put')
                                    @if ($canReceive && $ownerEditsClosed && ($previousClosed || $periodClosed))
                                        {{-- Changing a closed month without reopening it: the Owner says why (required by the server when it applies). --}}
                                        <label for="{{ $f }}-reason" class="sr-only">Reason for changing a closed month, {{ $r['name'] }}</label>
                                        <input id="{{ $f }}-reason" name="closed_reason" type="text" maxlength="200" placeholder="Reason" title="Reason for changing a closed month (required)" class="field min-h-9 w-28 py-1 text-[13px]">
                                    @endif
                                    <button class="btn btn-sm" aria-label="Save {{ $r['name'] }}">Save</button>
                                </form>
                            @endif
                            <a href="{{ route('inventory.card', [$r['id']] + $q) }}" data-drawer="#stock-card" data-drawer-title="Stock card · {{ $r['name'] }}" class="icon-btn" aria-label="Stock card for {{ $r['name'] }}" title="Stock card" data-row-target><x-icon name="eye" /></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10"><x-empty>{{ $term !== '' ? 'No matching products. Try a different name or code.' : ($needsStock ? 'No products need reordering.' : 'No products yet.') }}</x-empty></td></tr>
                @endforelse
                </tbody>
                <tfoot>
                <tr>
                    <td>Total · all products</td><td class="r">{{ fmt_num($sum('opening')) }}</td><td class="r">{{ fmt_num($sum('stock_in')) }}</td><td class="r">{{ fmt_num($sum('stock_out')) }}</td>
                    <td class="r">{{ fmt_num($sum('closing')) }}</td><td class="r">{{ fmt_num($sum('value_cost')) }}</td><td class="r">{{ fmt_num($sum('value_exfp')) }}</td><td></td><td></td><td class="sticky-end"></td>
                </tr>
                </tfoot>
            </table>
        </div>
        {{ $stockPage->links() }}
        <p class="text-[13px] text-muted"><b>In</b> = stock received + return invoices. <b>Out</b> = units invoiced with their bonus, plus transfers out (expired or damaged). <b>Closing</b> = opening + in − out. <b>Value at Ex-FP</b> = closing × the product’s Ex-FP price. <b>Lasts</b> = how many months the closing stock covers at the last three months’ pace. Prices and tax rates are under Products & prices.</p>
    </section>

    @if ($atDistributors && $atDistributors['distributors'])
        @php $held = $atDistributors['products']; @endphp
        @php $ours = $rows->sum('closing'); @endphp
        @php $theirs = collect($held)->sum('packs'); @endphp
        @php $gaps = collect($held)->sum('unknown'); @endphp
        <details class="card" @if (request()->boolean('print')) open @endif>
            <summary class="cursor-pointer font-bold">Our stock + distributors’ stock · end of {{ $period->format('F Y') }}</summary>
            <div class="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3.5">
                <x-kpi label="Our stock" :value="fmt_num($ours)" note="closing packs" />
                <x-kpi label="At distributors" :value="fmt_num($theirs)" :note="$atDistributors['distributors'].' '.str('distributor')->plural($atDistributors['distributors'])" />
                <x-kpi label="Total in the market" :value="fmt_num($ours + $theirs)" :note="$gaps ? 'some distributor figures missing' : 'all packs, with bonus'" />
            </div>
            <div class="table-wrap">
                <table class="data" data-cards="1 4">
                    <thead><tr>
                        <th scope="col">Product</th><th scope="col" class="r">Our stock</th><th scope="col" class="r">At distributors</th><th scope="col" class="r">Total</th><th scope="col">Distributor figures</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($rows as $r)
                        @php $d = $held[$r['id']] ?? ['packs' => 0, 'reported' => 0, 'expected' => 0, 'unknown' => 0]; @endphp
                        <tr>
                            <td class="font-bold">{{ $r['name'] }}</td>
                            <td class="r">{{ fmt_num($r['closing']) }}</td>
                            <td class="r">{{ fmt_num($d['packs']) }}</td>
                            <td class="r font-extrabold">{{ fmt_num($r['closing'] + $d['packs']) }}</td>
                            <td class="text-[13px]">
                                {{ collect(['reported' => 'from stock report', 'expected' => 'worked out'])->filter(fn ($l, $k) => $d[$k])->map(fn ($l, $k) => $d[$k].' '.$l)->join(' · ') ?: '–' }}
                                @if ($d['unknown'])<x-chip tone="warn">{{ $d['unknown'] }} unknown</x-chip>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><td>Total</td><td class="r">{{ fmt_num($ours) }}</td><td class="r">{{ fmt_num($theirs) }}</td><td class="r">{{ fmt_num($ours + $theirs) }}</td><td></td></tr></tfoot>
                </table>
            </div>
            <p class="m-0 text-[13px] text-muted">
                For each distributor: the closing count on its verified Sales &amp; Stock report, otherwise the closing worked out from its opening, our deliveries and its customer-wise file.
                @if ($gaps) <b>Unknown</b> means a distributor has no opening or no confirmed file for the month, so its packs are not in the total. @endif
                Shown here only: distributor stock never changes our stock.
                <a href="{{ route('sales.stock', $q) }}">Distributor stock</a> shows each distributor.
            </p>
        </details>
    @endif

    @if ($canReceive)
        <section id="receive" class="card scroll-mt-4" aria-labelledby="rcv-h" data-drawer-source>
            <h2 id="rcv-h" class="card-title">Receive stock</h2>
            <p class="m-0 text-[13px] text-muted">Use this when a delivery of goods arrives from the supplier or factory. It adds the units to stock and appears under Stock received.</p>
            <form method="post" action="{{ route('inventory.receipts.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
                    <label class="grid min-w-0 gap-1">Supplier account
                        <select name="supplier_account_id" class="field" data-search>
                            <option value="">Stock only or enter a new supplier</option>
                            @foreach($suppliers as $id=>$name)
                                <option value="{{ $id }}" @selected((string)old('supplier_account_id',request('supplier_account_id')) === (string)$id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <x-transaction-date id="r-date" name="received_on" label="Date received" :period="$period" />
                </div>
                <p class="text-muted text-sm">Select a supplier to add this delivery to its ledger. Enter the purchase rate for each product, including zero for free stock.</p>
                <details class="fold" @if(old('new_supplier')) open @endif>
                    <summary>New supplier with zero opening balance</summary>
                    <label class="grid gap-1">New company name<input name="new_supplier" class="field" maxlength="150" value="{{ old('new_supplier') }}"></label>
                    <p class="text-muted text-sm">For an existing balance, add the company in Supplier ledger first.</p>
                </details>
                <details class="fold" @if (old('supplier') || old('reference') || old('note')) open @endif>
                    <summary>Delivery number or note (optional)</summary>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label for="r-ref" class="label">Invoice or delivery number</label>
                            <input id="r-ref" name="reference" maxlength="100" value="{{ old('reference') }}" class="field">
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="r-sup" class="label">Stock-only supplier note (no ledger entry)</label>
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
                    <span class="w-full text-[12px] text-muted">Columns: product (code or name), units, unit_cost, batch, expiry (YYYY-MM-DD). Save an Excel sheet as CSV to upload it. Only the uploaded file will be used.</span>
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
