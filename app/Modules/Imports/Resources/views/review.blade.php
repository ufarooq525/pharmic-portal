@php
    $t = $totals;
    $statusChip = [$import->status->label(), $import->status->tone()];
    $attention = collect($customers)->where('attention', true)->count();
    $layouts = \App\Modules\Imports\Enums\ReportLayout::options();
    $bonusSource = $import->distributor->bonus_source;
    $failed = collect($import->checks)->reject(fn ($c) => $c['ok']);
    $reupload = route('imports.index', ['period' => $period->format('Y-m'), 'distributor' => $import->distributor_id]).'#upload';
@endphp
<x-layouts.app title="{{ $import->distributor->name }} · {{ $period->format('F Y') }}" description="Review of the customer-wise file from {{ $import->distributor->name }} for {{ $period->format('F Y') }}.">
    <x-page-header :title="$import->distributor->name.' · '.$period->format('F Y')">
        <x-chip :tone="$statusChip[1]" class="text-[13px]">{{ $statusChip[0] }}</x-chip>
        <a href="{{ route('imports.file', $import) }}" class="btn btn-sm">Open the PDF</a>
        <a href="{{ route('imports.index', ['period' => $period->format('Y-m')]) }}" class="btn btn-sm">All files</a>
        @if ($canDiscard && $failed->isEmpty())
            <form method="post" data-ajax action="{{ route('imports.discard', $import) }}" data-confirm="Discard this file? Nothing has been posted from it yet.">
                @csrf
                @method('delete')
                <button class="btn btn-sm">Wrong file? Discard</button>
            </form>
        @endif
    </x-page-header>
    <p class="-mt-3 text-muted">{{ $import->original_name }} · Uploaded {{ fmt_timestamp($import->created_at) }} · {{ $import->layout?->label() }} · header reads “{{ $import->distributor_in_file }}”</p>

    @if ($failed->isNotEmpty() && ! $import->isConfirmed())
        <section class="flex flex-wrap items-start gap-4 rounded-2xl border-2 border-bad bg-bad-soft p-4 text-bad" role="alert" aria-labelledby="wrong-h">
            <span class="flex size-11 flex-none items-center justify-center rounded-full bg-bad text-[22px] font-extrabold text-surface" aria-hidden="true">!</span>
            <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-1.5">
                {{-- Only the grand total disagrees: usually a misread figure the operator can correct, not a wrong file. --}}
                @php($totalsOnly = $failed->pluck('key')->all() === ['totals'] && $canMap)
                <h2 id="wrong-h" class="m-0 text-[18px] font-extrabold">{{ $totalsOnly ? 'The lines don’t match the file’s grand total' : 'This looks like the wrong file' }}</h2>
                <ul class="m-0 list-disc pl-5 font-semibold">
                    @foreach ($failed as $check)
                        <li>{{ $check['message'] }}</li>
                    @endforeach
                </ul>
                <p class="m-0">{{ $totalsOnly ? 'Nothing has been posted. Open the customers marked “Total differs” and correct the misread line against the PDF; or upload the right file.' : 'Nothing has been posted. Upload the right file, or discard this one.' }}</p>
            </div>
            @if ($canDiscard)
                <div class="flex flex-wrap gap-2 self-center">
                    <a href="{{ $reupload }}" class="btn border-transparent bg-bad text-surface">Upload the right file</a>
                    <form method="post" data-ajax action="{{ route('imports.discard', $import) }}" data-confirm="Discard this file? Nothing has been posted from it.">
                        @csrf
                        @method('delete')
                        <button class="btn border-bad bg-transparent text-bad">Discard</button>
                    </form>
                </div>
            @endif
        </section>
    @elseif ($import->isConfirmed() && $canReverse)
        <p class="m-0 rounded-[14px] bg-sunk px-3.5 py-3 text-[13px] text-muted">Posted by mistake? “Revert import” at the bottom takes its sales back out of the reports and removes customers this file added (invoices and stock are not affected). Keep the file to fix and confirm again, or remove it and upload the right one.</p>
    @endif

    <ul class="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-4" aria-label="Checks">
        @foreach ($import->checks as $check)
            <li class="flex items-start gap-2.5 rounded-[14px] px-3.5 py-[11px] font-semibold {{ $check['ok'] ? 'bg-ok-soft text-ok' : 'bg-bad-soft text-bad' }}">
                <span aria-hidden="true" class="font-extrabold">{{ $check['ok'] ? '✓' : '✕' }}</span>
                <span><span class="sr-only">{{ $check['ok'] ? 'Passed:' : 'Failed:' }}</span> {{ $check['message'] }}</span>
            </li>
        @endforeach
    </ul>

    @if ($allocated)
        {{-- The customer file prints no bonus: the distributor's Sales & Stock report gives it per product, shared out across customers. --}}
        <section id="stock-report" class="card scroll-mt-4" aria-labelledby="ssr-h">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="ssr-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c3)"><x-icon name="box" /></span>Sales &amp; Stock report · bonus</h2>
                @if ($import->hasStockReport())
                    <span class="flex flex-wrap items-center gap-2 text-[13px] text-muted">
                        {{ $import->stock_report_name }}
                        <a href="{{ route('imports.stock-report.file', $import) }}" class="btn btn-sm">Open the PDF</a>
                    </span>
                @endif
            </div>
            <p class="m-0 text-[13px] text-muted">This distributor’s customer file prints no bonus. Each product’s net bonus on its Sales &amp; Stock report is shared out across the customers who bought it, in proportion to the scheme. Product totals match the report; each customer’s share is an estimate.</p>

            @if ($reportWarnings)
                <ul class="m-0 grid list-none gap-2 p-0 sm:grid-cols-2" aria-label="Sales & Stock report checks">
                    @foreach ($reportWarnings as $check)
                        <li class="flex items-start gap-2.5 rounded-[14px] px-3.5 py-[11px] font-semibold {{ $check['ok'] ? 'bg-ok-soft text-ok' : 'bg-warn-soft text-warn' }}">
                            <span aria-hidden="true" class="font-extrabold">{{ $check['ok'] ? '✓' : '!' }}</span>
                            <span><span class="sr-only">{{ $check['ok'] ? 'Passed:' : 'Warning:' }}</span> {{ $check['message'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($reportProducts)
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                        <tr>
                            <th scope="col">Product on the report</th><th scope="col" class="r">Units in customer file</th><th scope="col" class="r">Units on report</th>
                            <th scope="col" class="r">Bonus on report</th><th scope="col" class="r">Bonus shared out</th><th scope="col"><span class="sr-only">Check</span></th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($reportProducts as $p)
                            <tr>
                                <td class="font-semibold">{{ $p['name'] }}</td>
                                <td class="r">{{ fmt_num($p['file_units']) }}</td>
                                <td class="r">{{ fmt_num($p['report_units']) }}</td>
                                <td class="r">{{ fmt_num($p['report_bonus']) }}</td>
                                <td class="r">{{ fmt_num($p['given']) }}</td>
                                <td>
                                    @if ($p['units_ok'] && $p['given_ok'])
                                        <x-chip tone="ok">Matches</x-chip>
                                    @else
                                        <x-chip tone="warn">{{ ! $p['units_ok'] ? 'Units differ' : 'Bonus not all given' }}</x-chip>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                        <tr>
                            <td>Total</td>
                            <td class="r">{{ fmt_num(array_sum(array_column($reportProducts, 'file_units'))) }}</td>
                            <td class="r">{{ fmt_num(array_sum(array_column($reportProducts, 'report_units'))) }}</td>
                            <td class="r">{{ fmt_num(array_sum(array_column($reportProducts, 'report_bonus'))) }}</td>
                            <td class="r">{{ fmt_num(array_sum(array_column($reportProducts, 'given'))) }}</td>
                            <td></td>
                        </tr>
                        </tfoot>
                    </table>
                </div>
            @endif

            @if ($canAttachStock)
                <form method="post" data-ajax action="{{ route('imports.stock-report', $import) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="flex flex-col gap-1.5">
                        <label for="stock-report-file" class="label">{{ $import->hasStockReport() ? 'Replace the Sales & Stock report' : 'Upload the Sales & Stock report for '.$period->format('F Y') }}</label>
                        <input id="stock-report-file" name="stock_report" type="file" accept="application/pdf,.pdf" required class="field w-auto bg-surface">
                    </div>
                    <button class="btn {{ $import->hasStockReport() ? '' : 'btn-primary' }}" data-busy-label="Reading…">Read the report</button>
                </form>
            @endif
        </section>
    @else
        {{-- The bonus comes from the customer file; the Sales & Stock report gives the distributor's stock. --}}
        <section id="stock-report" class="card scroll-mt-4" aria-labelledby="ssr-h">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="ssr-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c3)"><x-icon name="box" /></span>Sales &amp; Stock report · distributor stock</h2>
                @if ($import->hasStockReport())
                    <span class="flex flex-wrap items-center gap-2 text-[13px] text-muted">
                        {{ $import->stock_report_name }}
                        <a href="{{ route('imports.stock-report.file', $import) }}" class="btn btn-sm">Open the PDF</a>
                    </span>
                @endif
            </div>
            <p class="m-0 text-[13px] text-muted">Each product’s opening and closing stock on this report shows on <a class="font-semibold text-accent" href="{{ route('sales.stock', ['distributor' => $import->distributor_id, 'period' => $period->format('Y-m')]) }}">Distributor stock</a> and in Inventory → At distributors. The bonus still comes from the customer file. Ask the distributor to send it with every month’s file.</p>
            @if ($import->stock_report_checks)
                <ul class="m-0 grid list-none gap-2 p-0 sm:grid-cols-2" aria-label="Sales & Stock report checks">
                    @foreach ($import->stock_report_checks as $check)
                        <li class="flex items-start gap-2.5 rounded-[14px] px-3.5 py-[11px] font-semibold {{ $check['ok'] ? 'bg-ok-soft text-ok' : 'bg-warn-soft text-warn' }}">
                            <span aria-hidden="true" class="font-extrabold">{{ $check['ok'] ? '✓' : '!' }}</span>
                            <span><span class="sr-only">{{ $check['ok'] ? 'Passed:' : 'Warning:' }}</span> {{ $check['message'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($canAttachStock)
                <form method="post" data-ajax action="{{ route('imports.stock-report', $import) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="flex flex-col gap-1.5">
                        <label for="stock-report-file" class="label">{{ $import->hasStockReport() ? 'Replace the Sales & Stock report' : 'Upload the Sales & Stock report for '.$period->format('F Y') }}</label>
                        <input id="stock-report-file" name="stock_report" type="file" accept="application/pdf,.pdf" required class="field w-auto bg-surface">
                    </div>
                    <button class="btn {{ $import->hasStockReport() ? '' : 'btn-primary' }}" data-busy-label="Reading…">Read the report</button>
                </form>
            @elseif (! $import->hasStockReport() && auth()->user()->can('imports.upload'))
                <p class="m-0 text-[13px] text-muted">{{ $period->format('F Y') }} is closed: reopen it on the Closing checklist to add the report.</p>
            @endif
        </section>
    @endif

    @if ($unmapped)
        <section class="flex flex-col gap-3 rounded-2xl bg-warn-soft p-4 text-warn" aria-labelledby="map-h">
            <h2 id="map-h" class="m-0 text-[17px] font-extrabold">Link {{ count($unmapped) }} product {{ str('name')->plural(count($unmapped)) }}</h2>
            <p>This distributor spells these products in a way the portal has not seen before. Choose the product for each one and link them together; later files are recognised automatically.</p>
            @if ($canMap)
                {{-- Choose a product for each name, then link them all at once; a name left on "Choose" stays unlinked --}}
                <form method="post" data-ajax action="{{ route('imports.map', $import) }}" class="flex flex-col gap-2">
                    @csrf
                    @foreach ($unmapped as $name)
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="hidden" name="links[{{ $loop->index }}][name]" value="{{ $name }}">
                            <span class="min-w-48 font-bold">“{{ $name }}”</span>
                            <label for="map-{{ $loop->index }}" class="sr-only">Product for {{ $name }}</label>
                            <select id="map-{{ $loop->index }}" name="links[{{ $loop->index }}][product_id]" class="field w-auto min-w-64 bg-surface">
                                <option value="">Choose the product…</option>
                                @foreach ($products as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <button class="btn border-transparent bg-warn text-white">{{ count($unmapped) > 1 ? 'Link all' : 'Link' }}</button>
                        @if (count($unmapped) > 1)<span class="text-[13px]">Names left on “Choose the product…” stay unlinked.</span>@endif
                    </div>
                </form>
            @else
                @foreach ($unmapped as $name)
                    <p class="font-bold">“{{ $name }}”</p>
                @endforeach
            @endif
        </section>
    @endif

    <div class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-2.5">
        <x-kpi label="Customers" :value="fmt_num(count($customers))" :note="$newCustomers ? $newCustomers.' new to the register' : null" />
        <x-kpi label="Units + bonus" :value="fmt_num($t['units']).' + '.fmt_num($t['bonus'])" />
        <x-kpi label="Gross sales" :value="fmt_rs($t['value'], 2)" />
        <x-kpi label="Discount (10%)" :value="fmt_rs($t['discount'], 2)" />
        <x-kpi label="Net customer sales" :value="fmt_rs($t['net'], 2)" />
        <x-kpi label="Sales tax" :value="fmt_rs($t['sales_tax'], 2)" />
        <x-kpi label="Withholding tax" :value="fmt_rs($t['withholding_tax'], 2)" />
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="text-sm text-muted">The 10% discount applies to each gross line for reporting only. Taxes and ledger balances stay unchanged.</span>
        <a href="{{ route('imports.sales-export', $import) }}" class="btn btn-sm" download>Customer sales CSV</a>
        <x-pdf-actions :url="route('imports.sales-export', $import)" />
    </div>
    <section id="customers" class="card scroll-mt-4" aria-labelledby="cust-h">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="cust-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c1)"><x-icon name="store" /></span>Customer-wise data</h2>
            <div class="flex flex-wrap items-center gap-3">
                <nav class="flex flex-wrap items-center gap-1.5" aria-label="View customers or lines">
                    <span class="text-[13px] font-bold text-muted">View:</span>
                    <a href="{{ request()->fullUrlWithQuery(['view' => null, 'lines_page' => null, 'edit' => null]) }}" class="pill" @if ($view === 'customers') aria-current="page" @endif>Customers</a>
                    <a href="{{ request()->fullUrlWithQuery(['view' => 'lines', 'customers_page' => null, 'edit' => null]) }}" class="pill" @if ($view === 'lines') aria-current="page" @endif>Lines · {{ $lineCount }}</a>
                </nav>
                <nav class="flex flex-wrap items-center gap-1.5" aria-label="Show all or only those needing attention">
                    <span class="text-[13px] font-bold text-muted">Show:</span>
                    <a href="{{ request()->fullUrlWithQuery(['show' => null, 'customers_page' => null, 'lines_page' => null]) }}" class="pill" @if (! $attentionOnly) aria-current="page" @endif>All · {{ count($customers) }}</a>
                    <a href="{{ request()->fullUrlWithQuery(['show' => 'attention', 'customers_page' => null, 'lines_page' => null]) }}" class="pill" @if ($attentionOnly) aria-current="page" @endif>Needs attention · {{ $attention }}</a>
                </nav>
                @if ($canMap && $view === 'customers')
                    <a href="{{ request()->fullUrlWithQuery(['edit' => $editRows ? null : 1]) }}" class="btn btn-sm">{{ $editRows ? 'Done editing' : 'Edit in table' }}</a>
                @endif
            </div>
        </div>

        @if ($view === 'lines')
            {{-- Every line of the file in one table; with corrections allowed, each row saves on its own. --}}
            <div class="table-wrap">
                <table class="data" @unless ($canMap) data-cards="1 3 4 5 6 7" @endunless>
                    <thead>
                    <tr>
                        <th scope="col">Customer</th><th scope="col">In the file</th><th scope="col">Product</th>
                        <th scope="col" class="r">Units</th><th scope="col" class="r">Bonus</th><th scope="col" class="r">{{ $canMap ? 'Gross value Rs' : 'Net sales Rs' }}</th>
                        <th scope="col" class="sticky-end"><span class="sr-only">{{ $canMap ? 'Save or remove' : 'View' }}</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($shownLines as $n => $l)
                        <tr @if (! $l['product']) class="bg-bad-soft" @endif>
                            <td class="min-w-[180px]">
                                <span class="block font-bold">
                                    {{ $l['customer']['name'] }}
                                    @if ($canMap)<a href="{{ route('imports.customer', [$import, $l['customer']['index']]) }}" data-drawer="#customer-card" data-drawer-title="{{ $l['customer']['name'] }}" class="icon-btn ml-1 align-middle" aria-label="View {{ $l['customer']['name'] }} with the PDF" title="View with the PDF"><x-icon name="eye" :size="16" /></a>@endif
                                </span>
                                <span class="text-[13px] text-muted">{{ $l['customer']['code'] ? 'Code '.$l['customer']['code'].' · ' : '' }}{{ $l['customer']['area'] ?: 'No area' }}</span>
                                @if ($l['customer']['total_ok'] === false)<x-chip tone="bad" class="ml-1">Total differs</x-chip>@endif
                            </td>
                            <td>
                                <span class="font-mono text-[13px]">{{ $l['code_in_file'] ? $l['code_in_file'].' · ' : '' }}{{ $l['name_in_file'] }}</span>
                                @if ($l['added'])<x-chip tone="info" class="ml-1.5" title="Not in the PDF: added by hand">Added</x-chip>
                                @elseif ($l['edited'])<x-chip tone="info" class="ml-1.5" title="{{ $l['read_as'] }}">Edited</x-chip>@endif
                                @if ($l['source_text'])<span class="block font-mono text-[11.5px] text-muted" title="The line as printed in the PDF">Page {{ $l['source_page'] }}: {{ $l['source_text'] }}</span>@endif
                            </td>
                            @if ($canMap)
                                @include('imports::_line-row', ['l' => $l, 'label' => ($l['product'] ?? $l['name_in_file']).' of '.$l['customer']['name']])
                            @else
                                <td class="font-semibold">{{ $l['product'] ?? 'Not linked' }}
                                    @if ($l['credit']?->rep_source === 'review')
                                        <span class="block text-sm text-warn">Needs review · Rep changed during the month. No rep credited.</span>
                                    @elseif ($l['credit'])
                                        <span class="block text-sm text-muted">{{ $l['credit']->name ?? 'No rep credited' }}</span>
                                    @endif
                                </td>
                                <td class="r">{{ fmt_num($l['units']) }}</td>
                                <td class="r">{{ fmt_num($l['bonus']) }}@if ($l['bonus_estimated'] ?? false)<span class="ml-1 text-[11px] font-bold text-muted" title="Share of the bonus on the Sales & Stock report: an estimate">est.</span>@endif</td>
                                @include('imports::_gross-net', ['row' => $l])
                                <td class="sticky-end text-right">
                                    <a href="{{ route('imports.customer', [$import, $l['customer']['index']]) }}" data-drawer="#customer-card" data-drawer-title="{{ $l['customer']['name'] }}" class="icon-btn" aria-label="View {{ $l['customer']['name'] }} with the PDF" title="View with the PDF"><x-icon name="eye" /></a>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-empty>No lines to show.</x-empty></td></tr>
                    @endforelse
                    @if ($canMap)
                        @include('imports::_new-line-row', ['customers' => $customers, 'lead' => 'Add a line the machine missed', 'bonusEditable' => $bonusEditable])
                    @endif
                    </tbody>
                </table>
            </div>
            {{ $shownLines->links() }}
            <p class="text-[13px] text-muted">{{ $canMap ? 'Correct a misread figure in its row and press Save; value left empty is worked out from the month’s trade price. After each change the lines are checked against the file’s grand total again.' : 'Every line read from the file.' }}</p>
        @else
        <div class="table-wrap">
            <table class="data" @unless ($editRows) data-cards="1 2 3 4 5 8 9" @endunless>
                <thead>
                <tr>
                    <th scope="col">Customer</th><th scope="col">Medical rep</th><th scope="col" class="r">Units</th><th scope="col" class="r">Bonus</th>
                    <th scope="col" class="r">Net sales Rs</th><th scope="col" class="r">Sales tax</th><th scope="col" class="r">WHT</th><th scope="col">Status</th>
                    <th scope="col" class="sticky-end"><span class="sr-only">View</span></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($shown as $c)
                    {{-- Hover a customer to see the medicines they bought (one line each) --}}
                    <tr @unless ($editRows) title="{{ collect($c['lines'])->map(fn ($l) => ($l['product'] ?? $l['name_in_file']).': '.fmt_num($l['units']).' units'.($l['bonus'] ? ' + '.fmt_num($l['bonus']).' bonus' : '').', Rs '.fmt_num($l['value']))->join("\n") }}" @endunless>
                        <td class="min-w-[200px]">
                            @if ($editRows)
                                {{-- Name, code and area right in the row; Save at the end of the row --}}
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ([['name', 'Name', 'min-w-44 flex-1'], ['code', 'Code', 'w-20'], ['area', 'Area', 'w-36']] as [$field, $fieldLabel, $width])
                                        <label for="cust-{{ $c['index'] }}-{{ $field }}" class="sr-only">{{ $fieldLabel }} of {{ $c['name'] }}</label>
                                        <input id="cust-{{ $c['index'] }}-{{ $field }}" name="{{ $field }}" form="cust-{{ $c['index'] }}" type="text" value="{{ $c[$field] }}" placeholder="{{ $fieldLabel }}" @if ($field === 'name') required @endif class="field min-h-9 py-1 text-[13px] {{ $width }}">
                                    @endforeach
                                </div>
                                @if ($c['edited'])<span class="mt-1 block text-[13px] text-muted">{{ $c['read_as'] }}</span>@endif
                            @else
                                <span class="block font-bold">{{ $c['name'] }}@if ($c['edited'])<x-chip tone="info" class="ml-1.5 align-middle" title="{{ $c['read_as'] }}">Edited</x-chip>@endif</span>
                                <span class="text-[13px] text-muted">{{ $c['code'] ? 'Code '.$c['code'].' · ' : '' }}{{ $c['area'] ?: 'No area' }}</span>
                            @endif
                        </td>
                        @if ($repChoices)
                            {{-- Choose the rep right here; a new customer gets it when the file is confirmed --}}
                            <td>
                                <form method="post" action="{{ route('imports.customer.rep', [$import, $c['index']]) }}" data-ajax>
                                    @csrf @method('put')
                                    <label for="rep-{{ $c['index'] }}" class="sr-only">Medical rep for {{ $c['name'] }}</label>
                                    <select id="rep-{{ $c['index'] }}" name="rep" data-autosubmit class="field min-h-9 w-auto max-w-44 py-1 text-[13px] {{ $c['rep_ids'] ? '' : 'border-warn text-warn' }}">
                                        <option value="">Not assigned</option>
                                        @foreach ($repChoices as $r)
                                            <option value="{{ $r->id }}" @selected(($c['rep_ids'][0] ?? null) === $r->id)>{{ $r->name }} · {{ $r->territory->name }}</option>
                                        @endforeach
                                    </select>
                                    @if ($c['rep_on_confirm'])<span class="mt-0.5 block text-[11px] text-muted">Given on confirming</span>@endif
                                </form>
                            </td>
                        @else
                            <td class="text-[13px] {{ $c['reps'] ? '' : 'text-warn' }}">{{ $c['reps'] ?: 'Not assigned' }}</td>
                        @endif
                        <td class="r">{{ fmt_num($c['units']) }}</td>
                        <td class="r">{{ fmt_num($c['bonus']) }}@if ($c['bonus_estimated'])<span class="ml-1 text-[11px] font-bold text-muted" title="Share of the bonus on the Sales & Stock report: an estimate">est.</span>@endif</td>
                        @include('imports::_gross-net', ['row' => $c])
                        <td class="r">{{ fmt_num($c['sales_tax']) }}</td>
                        <td class="r">{{ fmt_num($c['withholding_tax']) }}</td>
                        <td><x-chip :tone="$c['tone']">{{ $c['status'] }}</x-chip></td>
                        <td class="sticky-end whitespace-nowrap text-right">
                            {{-- The customer's medicines with units, bonus (and how it was decided), value and taxes; Esc or a click outside closes it --}}
                            <button type="button" popovertarget="lines-{{ $c['index'] }}" class="icon-btn" aria-label="Medicines of {{ $c['name'] }}" title="Medicines and bonus"><x-icon name="info" /></button>
                            <div id="lines-{{ $c['index'] }}" popover title="" class="m-auto w-[min(720px,calc(100vw-32px))] whitespace-normal rounded-2xl border border-line bg-surface p-5 text-left shadow-lg backdrop:bg-ink/20">
                                <div class="mb-3 flex items-start justify-between gap-3">
                                    <div>
                                        <h3 class="m-0 text-[15px] font-bold">{{ $c['name'] }}</h3>
                                        <span class="text-[13px] text-muted">{{ $c['code'] ? 'Code '.$c['code'].' · ' : '' }}{{ $c['area'] ?: 'No area' }} · {{ count($c['lines']) }} {{ str('medicine')->plural(count($c['lines'])) }}</span>
                                    </div>
                                    <button type="button" popovertarget="lines-{{ $c['index'] }}" popovertargetaction="hide" class="btn btn-sm">Close</button>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="data" data-cards="1 2 3 4 5 6">
                                        <thead><tr>
                                            <th scope="col">Medicine</th><th scope="col" class="r">Units</th><th scope="col" class="r">Bonus</th>
                                            <th scope="col" class="r">Net sales Rs</th><th scope="col" class="r">Sales tax</th><th scope="col" class="r">WHT</th>
                                        </tr></thead>
                                        <tbody>
                                        @foreach ($c['lines'] as $l)
                                            <tr>
                                                <td>
                                                    <span class="block font-semibold">{{ $l['product'] ?? $l['name_in_file'] }}</span>
                                                    @if ($l['product'] && $l['name_in_file'] !== $l['product'])<span class="block text-[13px] text-muted">In the file: {{ $l['name_in_file'] }}</span>@endif
                                                    <span class="block text-[13px] text-muted">{{ $l['bonus_why'] }}</span>
                                                </td>
                                                <td class="r">{{ fmt_num($l['units']) }}</td>
                                                <td class="r">{{ fmt_num($l['bonus']) }}@if ($l['bonus_estimated'])<span class="ml-1 text-[11px] font-bold text-muted">est.</span>@endif</td>
                                                @include('imports::_gross-net', ['row' => $l])
                                                <td class="r">{{ fmt_num($l['sales_tax']) }}</td>
                                                <td class="r">{{ fmt_num($l['withholding_tax']) }}</td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                        <tfoot><tr>
                                            <td>Total</td><td class="r">{{ fmt_num($c['units']) }}</td><td class="r">{{ fmt_num($c['bonus']) }}</td>
                                            @include('imports::_gross-net', ['row' => $c])<td class="r">{{ fmt_num($c['sales_tax']) }}</td><td class="r">{{ fmt_num($c['withholding_tax']) }}</td>
                                        </tr></tfoot>
                                    </table>
                                </div>
                            </div>
                            {{-- Opens the customer's lines next to the PDF at that customer's page --}}
                            <a href="{{ route('imports.customer', [$import, $c['index']]) }}" data-drawer="#customer-card" data-drawer-title="{{ $c['name'] }}" class="icon-btn" aria-label="View {{ $c['name'] }} with the PDF" title="View with the PDF" data-row-target><x-icon name="eye" /></a>
                            @if ($editRows)
                                <form id="cust-{{ $c['index'] }}" method="post" action="{{ route('imports.customer.update', [$import, $c['index']]) }}" data-ajax class="inline">
                                    @csrf @method('put')
                                    <button class="btn btn-sm" aria-label="Save {{ $c['name'] }}">Save</button>
                                </form>
                            @elseif ($canMap)
                                <a href="{{ request()->fullUrlWithQuery(['edit_customer' => $c['index']]) }}#customer-edit" data-drawer="#customer-edit" data-drawer-title="Correct {{ $c['name'] }}" class="icon-btn" aria-label="Correct the name, code or area of {{ $c['name'] }}" title="Correct name, code or area"><x-icon name="pencil" /></a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty>Every customer in this file is ready.</x-empty></td></tr>
                @endforelse
                </tbody>
                <tfoot>
                <tr>
                    <td>File total · {{ count($customers) }} {{ str('customer')->plural(count($customers)) }}</td><td></td>
                    <td class="r">{{ fmt_num($totals['units']) }}</td><td class="r">{{ fmt_num($totals['bonus']) }}</td>@include('imports::_gross-net', ['row' => $totals])
                    <td class="r">{{ fmt_num($totals['sales_tax']) }}</td><td class="r">{{ fmt_num($totals['withholding_tax']) }}</td><td></td><td class="sticky-end"></td>
                </tr>
                </tfoot>
            </table>
        </div>
        {{ $shown->links() }}
        @endif
        <p class="text-[13px] text-muted">Click a customer to see its product lines next to the PDF{{ $canMap ? ' and correct them there; correct a name, code or area with the pencil or “Edit in table”' : '' }}.{{ $repChoices ? ' Choose each customer’s medical rep in its row: a customer already in the register gets it now, a new customer when the file is confirmed, and its lines are credited to that rep.' : '' }} Bonus: {{ lcfirst($bonusSource->label()) }} (<a href="{{ route('distributors.index', ['distributor' => $import->distributor_id]) }}">change</a>). Taxes use each product’s rates for {{ $period->format('F Y') }}.</p>
    </section>

    @if ($canMap && request()->filled('edit_customer') && ($editing = collect($customers)->firstWhere('index', request()->integer('edit_customer'))))
        <section id="customer-edit" class="card flex flex-col gap-4" aria-labelledby="ce-h" data-drawer-source>
            <h2 id="ce-h" class="card-title">Correct {{ $editing['name'] }}</h2>
            <p class="m-0 text-[13px] text-muted">
                {{ $editing['read_as'] ?? 'As read from the PDF.' }} {{ count($editing['lines']) === 1 ? 'Its line moves' : 'Its '.count($editing['lines']).' lines move' }} with it. On confirming, the customer register uses these details.
            </p>
            @include('imports::_customer-form', ['customer' => $editing, 'id' => 'edit-cust'])
        </section>
    @endif

    <div class="action-bar max-sm:static">
        <span>{{ fmt_num($t['units']) }} units + {{ fmt_num($t['bonus']) }} bonus sold on · {{ fmt_rs($t['value'], 2) }} gross · {{ fmt_rs($t['net'], 2) }} net · ST {{ fmt_rs($t['sales_tax'],2) }} · WHT {{ fmt_rs($t['withholding_tax'],2) }}</span>
        @if ($canConfirm)
            <form method="post" data-ajax action="{{ route('imports.confirm', $import) }}">
                @csrf
                <button class="btn btn-go">Confirm and post</button>
            </form>
        @elseif ($canReverse)
            <form method="post" data-ajax action="{{ route('imports.reverse', $import) }}" class="flex flex-wrap items-center gap-2"
                  data-confirm="Revert this import? Its sales come out of the reports. Invoices, stock and incentive are not affected.">
                @csrf
                <label for="revert-mode" class="sr-only">After reverting</label>
                <select id="revert-mode" name="remove_file" class="field min-h-10 w-auto border-white/25 bg-transparent py-1.5 text-white [&>option]:text-ink">
                    <option value="0">Keep the file for review</option>
                    <option value="1">Remove the file too</option>
                </select>
                <button class="btn btn-destructive" data-busy-label="Reverting…">Revert import</button>
            </form>
        @else
            <span class="font-bold">
                @if ($import->isConfirmed()) Confirmed {{ $import->confirmed_at?->format('j M Y, g:i a') }}
                @elseif ($import->status === \App\Modules\Imports\Enums\ImportStatus::Blocked && collect($import->checks)->reject(fn ($c) => $c['ok'])->pluck('key')->all() === ['totals']) {{ $canMap ? 'Correct the lines until they match the file’s grand total' : 'The lines don’t match the file’s grand total yet' }}
                @elseif ($import->status === \App\Modules\Imports\Enums\ImportStatus::Blocked) Wrong file: upload the right one or discard this
                @elseif ($unmapped) Link every product before confirming
                @else Waiting for Accounts to confirm
                @endif
            </span>
        @endif
    </div>
</x-layouts.app>
