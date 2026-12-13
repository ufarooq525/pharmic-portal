@php
    $sum = fn ($k) => $rows->sum($k);
    $stockPage = \App\Support\Paginate::collection($rows, 50, 'stock_page');
    $q = ['period' => $period->format('Y-m')];
    $levels = ['out' => ['Out of stock', 'bad'], 'low' => ['Reorder', 'warn'], 'ok' => ['OK', 'ok']];
@endphp
<x-layouts.app title="Inventory" description="Stock movement and closing stock for {{ $period->format('F Y') }}.">
    @include('sales::_inventory-header', ['tab' => 'stock', 'sub' => 'What you have in '.$period->format('F Y').': the stock you started the month with, what came in, what went out, and what is left. Click a product to see every movement.'])

    <div class="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3.5">
        <x-kpi label="Closing units" :value="fmt_num($sum('closing'))" note="all products" />
        <x-kpi label="Stock value at cost" :value="fmt_rs($sum('value_cost'))" note="closing stock" />
        <x-kpi label="Value at Ex-FP" :value="fmt_rs($sum('value_exfp'))" note="closing stock" />
        <x-kpi label="Need reordering" :value="fmt_num($rows->where('level', '!=', 'ok')->count())" note="under 1.5 months of cover" />
    </div>

    <section class="card flex flex-col gap-4" aria-labelledby="inv-h">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="inv-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c5)"><x-icon name="warehouse" /></span>Stock by product</h2>
            @if ($canReceive || $canEditRates)
                <a href="{{ request()->fullUrlWithQuery(['edit' => $editRows ? null : 1]) }}" class="btn btn-sm">{{ $editRows ? 'Done' : 'Correct starting stock' }}</a>
            @endif
        </div>
        @if ($editRows)
            <p class="m-0 text-[13px] text-muted">
                Correct a row and press its Save.
                @if ($canReceive) Starting stock is the stock you had when you began using the portal{{ ($first = $starting->min('moved_on')) ? ' ('.$first->format('j M Y').')' : '' }}; every month’s opening and closing is worked out from it. For stock that arrived later, use Receive stock. @endif
            </p>
        @endif
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th scope="col">Product</th><th scope="col" class="r">{{ $editRows && $canReceive ? 'Starting stock' : 'Opening' }}</th>
                    <th scope="col" class="r" title="Stock received + return invoices">In</th><th scope="col" class="r" title="Invoiced units + bonus + Transfer out">Out</th>
                    <th scope="col" class="r">Closing</th><th scope="col" class="r">Value at cost</th><th scope="col" class="r">Lasts</th><th scope="col">Status</th>
                    <th scope="col" class="sticky-end"><span class="sr-only">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($stockPage as $r)
                    <tr @unless ($editRows) title="Open the stock card: every movement of {{ $r['name'] }}" @endunless>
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
                            <td class="font-bold"><span class="row-name">{{ $r['name'] }}</span></td>
                        @endif
                        @if ($editRows && $canReceive)
                            <td class="r">
                                <label for="{{ $f }}-opening" class="sr-only">Starting stock of {{ $r['name'] }}</label>
                                <input id="{{ $f }}-opening" name="opening" form="{{ $f }}" type="number" step="0.01" min="0" value="{{ (float) ($starting[$r['id']]->units ?? 0) }}" required class="field num min-h-9 w-24 py-1 text-right text-[13px]">
                            </td>
                        @else
                            <td class="r">{{ fmt_num($r['opening']) }}</td>
                        @endif
                        <td class="r" title="Received {{ fmt_num($r['purchases']) }} · returned {{ fmt_num($r['returned']) }}">{{ fmt_num($r['stock_in']) }}</td>
                        <td class="r" title="Invoiced {{ fmt_num($r['sold']) }} + bonus {{ fmt_num($r['bonus']) }} · transferred out {{ fmt_num($r['transferred']) }}">{{ fmt_num($r['stock_out']) }}</td>
                        <td class="r font-extrabold">{{ fmt_num($r['closing']) }}</td>
                        <td class="r">{{ fmt_num($r['value_cost']) }}</td>
                        <td class="r">{{ $r['cover'] !== null ? fmt_num($r['cover'], 1).' mo' : '–' }}</td>
                        <td><x-chip :tone="$levels[$r['level']][1]">{{ $levels[$r['level']][0] }}</x-chip></td>
                        <td class="sticky-end whitespace-nowrap text-right">
                            {{-- Row click opens the stock card (every movement) in the drawer. --}}
                            @if ($editRows)
                                <form id="{{ $f }}" method="post" action="{{ route('inventory.products.update', [$r['id']] + $q) }}" data-ajax class="inline">
                                    @csrf @method('put')
                                    <button class="btn btn-sm" aria-label="Save {{ $r['name'] }}">Save</button>
                                </form>
                            @endif
                            <a href="{{ route('inventory.card', [$r['id']] + $q) }}" data-drawer="#stock-card" data-drawer-title="Stock card · {{ $r['name'] }}" class="icon-btn" aria-label="Stock card for {{ $r['name'] }}" title="Stock card" data-row-target><x-icon name="eye" /></a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                <tr>
                    <td>Total</td><td class="r">{{ fmt_num($sum('opening')) }}</td><td class="r">{{ fmt_num($sum('stock_in')) }}</td><td class="r">{{ fmt_num($sum('stock_out')) }}</td>
                    <td class="r">{{ fmt_num($sum('closing')) }}</td><td class="r">{{ fmt_num($sum('value_cost')) }}</td><td></td><td></td><td class="sticky-end"></td>
                </tr>
                </tfoot>
            </table>
        </div>
        {{ $stockPage->links() }}
        <p class="text-[13px] text-muted"><b>In</b> = stock received + return invoices. <b>Out</b> = units invoiced with their bonus, plus transfers out (expired or damaged). <b>Closing</b> = opening + in − out. <b>Lasts</b> = how many months the closing stock covers at the last three months’ pace. Prices and tax rates are under Products & prices.</p>
    </section>

    @if ($canReceive)
        <section id="receive" class="card scroll-mt-4" aria-labelledby="rcv-h" data-drawer-source>
            <h2 id="rcv-h" class="card-title">Receive stock</h2>
            <p class="m-0 text-[13px] text-muted">Use this when a delivery of goods arrives from the supplier or factory. It adds the units to stock and appears under Stock received.</p>
            <form method="post" action="{{ route('inventory.receipts.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
                    <div class="flex flex-col gap-1.5">
                        <label for="r-date" class="label">Date received</label>
                        <input id="r-date" name="received_on" type="date" required max="{{ now()->toDateString() }}" value="{{ old('received_on', \App\Support\Period::defaultDay($period)) }}" data-working-month="{{ $period->format('Y-m') }}" class="field">
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="r-ref" class="label">Invoice / GRN no.</label>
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

                <div class="flex flex-wrap items-center gap-3 rounded-[14px] bg-sunk px-3.5 py-3">
                    <label for="r-file" class="font-bold">Upload a stock file (CSV)</label>
                    <input id="r-file" name="file" type="file" accept=".csv,text/csv" class="text-[13px] file:mr-3 file:rounded-[10px] file:border-0 file:bg-seg file:px-3 file:py-2 file:font-bold file:text-ink">
                    <a href="{{ route('inventory.receipts.template') }}" class="text-[13px]">Download the template</a>
                    <span class="w-full text-[13px] text-muted">Columns: product (code or name), units, unit_cost. Save an Excel sheet as CSV to upload it. If a file is chosen, the rows below are ignored.</span>
                </div>

                <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
                    <legend class="mb-2 font-bold">Or enter by hand</legend>
                    @for ($i = 0; $i < 5; $i++)
                        <div class="grid gap-2 sm:grid-cols-[minmax(200px,2fr)_130px_190px]">
                            <label for="l{{ $i }}-p" class="sr-only">Product {{ $i + 1 }}</label>
                            <select id="l{{ $i }}-p" name="lines[{{ $i }}][product_id]" class="field">
                                <option value="">Product…</option>
                                @foreach ($products as $p)
                                    <option value="{{ $p->id }}" @selected(old("lines.$i.product_id", $i === 0 ? request()->integer('product') : null) == $p->id)>{{ $p->name }}</option>
                                @endforeach
                            </select>
                            <label for="l{{ $i }}-u" class="sr-only">Units {{ $i + 1 }}</label>
                            <input id="l{{ $i }}-u" name="lines[{{ $i }}][units]" type="number" min="1" step="1" placeholder="Units" value="{{ old("lines.$i.units") }}" class="field num">
                            <label for="l{{ $i }}-c" class="sr-only">Unit cost {{ $i + 1 }}</label>
                            <input id="l{{ $i }}-c" name="lines[{{ $i }}][unit_cost]" type="number" min="0" step="0.01" placeholder="Unit cost (optional)" value="{{ old("lines.$i.unit_cost") }}" class="field num">
                        </div>
                    @endfor
                </fieldset>
                <div><button class="btn btn-primary" data-busy-label="Posting…">Post to stock</button></div>
            </form>
        </section>
    @endif

</x-layouts.app>
