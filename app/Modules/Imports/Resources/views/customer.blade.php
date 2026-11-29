{{-- One customer of an import, for the review drawer (#customer-card): what was read, next to the PDF at that customer's page. --}}
@php
    $c = $customer;
    $pdf = route('imports.view', $import).'#page='.($page ?? 1).'&zoom=page-width';
@endphp
<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $c['name'] }} · {{ $import->distributor->name }}</title>
    <meta name="robots" content="noindex, nofollow, noarchive">
    @include('partials.view-transition-guard')
    @vite(['resources/css/app.css'])
</head>
<body class="mx-auto flex max-w-[1000px] flex-col gap-5 p-6">
<section id="customer-card" class="card flex flex-col gap-4">
    <h2 class="card-title">{{ $c['name'] }}</h2>

    <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-[13px] text-muted">
        <x-chip :tone="$c['tone']">{{ $c['status'] }}</x-chip>
        @if ($c['edited'])<x-chip tone="info" title="{{ $c['read_as'] }}">Edited</x-chip>@endif
        <span>{{ $c['code'] ? 'Code '.$c['code'] : 'No customer code in the file' }}</span>
        <span>{{ $c['area'] ?: 'No area' }}</span>
        <span class="{{ $c['reps'] ? '' : 'font-semibold text-warn' }}">Medical rep: {{ $c['reps'] ?: 'not assigned' }}</span>
    </div>

    {{-- The same rep control as the Customers page; a customer joins the register when its first file is confirmed. --}}
    @if ($reps && $c['customer_id'])
        <form method="post" action="{{ route('customers.reps', $c['customer_id']) }}" class="flex flex-wrap items-center gap-1.5">
            @csrf @method('put')
            @foreach ([1, 2] as $slot)
                <label for="drawer-rep{{ $slot }}" class="sr-only">{{ $slot === 1 ? 'Medical rep' : 'Second rep (50/50)' }} for {{ $c['name'] }}</label>
                <select id="drawer-rep{{ $slot }}" name="rep_{{ $slot }}" class="field min-h-9 w-auto max-w-48 py-1 text-[13px] {{ $slot === 1 && ! $c['rep_ids'] ? 'border-warn' : '' }}">
                    <option value="">{{ $slot === 1 ? 'No rep' : '+ second rep' }}</option>
                    @foreach ($reps as $r)
                        <option value="{{ $r->id }}" @selected(($c['rep_ids'][$slot - 1] ?? null) === $r->id)>{{ $r->name }} · {{ $r->territory->name }}</option>
                    @endforeach
                </select>
            @endforeach
            <button class="btn btn-sm">Save</button>
        </form>
    @elseif (! $c['customer_id'] && ! $c['reps'])
        <p class="m-0 text-[13px] text-muted">A medical rep can be assigned once this file is confirmed: the customer is added to the register then (here or on the Customers page).</p>
    @endif

    @if ($canEdit)
        <details>
            <summary class="cursor-pointer text-[13px] font-semibold text-muted">Correct the name, code or area</summary>
            <div class="mt-3 flex flex-col gap-3">
                @if ($c['read_as'])<p class="m-0 text-[13px] text-muted">{{ $c['read_as'] }}.</p>@endif
                @include('imports::_customer-form', ['customer' => $c, 'id' => 'drawer-cust'])
            </div>
        </details>
    @endif

    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-5">
        @foreach ([['Units', $c['units']], ['Bonus', $c['bonus']], ['Value, Rs', $c['value']], ['Sales tax', $c['sales_tax']], ['WHT', $c['withholding_tax']]] as [$label, $value])
            <div class="flex flex-col gap-0.5 rounded-2xl bg-sunk px-3.5 py-2.5">
                <span class="text-[12px] font-bold text-muted">{{ $label }}</span>
                <span class="num text-[17px] font-semibold">{{ fmt_num($value) }}</span>
            </div>
        @endforeach
    </div>

    @if ($c['lines'])
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th scope="col">In the file</th><th scope="col">Product</th><th scope="col" class="r">Units</th><th scope="col" class="r">Bonus</th>
                    <th scope="col" class="r">Value Rs</th><th scope="col" class="r">Sales tax</th><th scope="col" class="r">WHT</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($c['lines'] as $l)
                    <tr @if (! $l['product']) class="bg-bad-soft" @endif>
                        <td>
                            <span class="font-mono text-[12.5px]">{{ $l['code_in_file'] ? $l['code_in_file'].' · ' : '' }}{{ $l['name_in_file'] }}</span>
                            @if ($l['added'])<x-chip tone="info" class="ml-1.5" title="Not in the PDF: added by hand">Added</x-chip>
                            @elseif ($l['edited'])<x-chip tone="info" class="ml-1.5" title="{{ $l['read_as'] }}">Edited</x-chip>@endif
                            @if ($l['read_as'])<span class="block text-[12px] text-muted">{{ $l['read_as'] }}</span>@endif
                            @if ($l['note'])<span class="block text-[12px] {{ $l['product'] ? 'text-muted' : 'font-semibold text-bad' }}">{{ $l['note'] }}</span>@endif
                            <span class="block text-[12px] text-muted">{{ $l['bonus_why'] }}</span>
                            @if ($l['source_text'])
                                <span class="mt-1 block rounded-md bg-sunk px-2 py-1 font-mono text-[11.5px] text-muted" title="The line as printed in the PDF">Page {{ $l['source_page'] }}: {{ $l['source_text'] }}</span>
                            @endif
                        </td>
                        <td class="font-semibold">{{ $l['product'] ?? 'Not linked' }}</td>
                        <td class="r">{{ fmt_num($l['units']) }}</td>
                        <td class="r">{{ fmt_num($l['bonus']) }}@if ($l['bonus_estimated'] ?? false)<span class="ml-1 text-[11px] font-bold text-muted" title="Share of the bonus on the Sales & Stock report: an estimate">est.</span>@endif</td>
                        <td class="r">{{ fmt_num($l['value']) }}</td>
                        <td class="r">{{ $l['sales_tax_rate'] !== null ? fmt_pct($l['sales_tax_rate']).' · '.fmt_num($l['sales_tax']) : '–' }}</td>
                        <td class="r">{{ $l['withholding_tax_rate'] !== null ? fmt_pct($l['withholding_tax_rate']).' · '.fmt_num($l['withholding_tax']) : '–' }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                <tr>
                    <td>Customer total</td><td></td>
                    <td class="r">{{ fmt_num($c['units']) }}</td><td class="r">{{ fmt_num($c['bonus']) }}</td><td class="r">{{ fmt_num($c['value']) }}</td>
                    <td class="r">{{ fmt_num($c['sales_tax']) }}</td><td class="r">{{ fmt_num($c['withholding_tax']) }}</td>
                </tr>
                @if ($c['file_units'] !== null)
                    <tr>
                        <td colspan="2">
                            Printed in the PDF
                            <span class="ml-1 {{ $c['total_ok'] ? 'text-ok' : 'text-bad' }}">{{ $c['total_ok'] ? '✓ matches the lines read' : '✕ does not match the lines read' }}</span>
                        </td>
                        <td class="r">{{ fmt_num($c['file_units']) }}</td>
                        <td class="r">{{ $c['file_bonus'] !== null ? fmt_num($c['file_bonus']) : '–' }}</td>
                        <td class="r">{{ $c['file_value'] !== null ? fmt_num($c['file_value']) : '–' }}</td>
                        <td></td><td></td>
                    </tr>
                @endif
                </tfoot>
            </table>
        </div>
    @else
        <x-empty>Listed in the file with no product lines.</x-empty>
    @endif

    {{-- Correcting what was read: one form per line (Save), a separate one to remove it, and one to add a missed line. --}}
    @if ($canEdit)
        <details @if (! $c['lines'] || $c['total_ok'] === false) open @endif>
            <summary class="cursor-pointer text-[13px] font-semibold text-muted">Correct the lines</summary>
            <div class="mt-3 flex flex-col gap-3">
                <p class="m-0 text-[13px] text-muted">
                    Fix a figure the machine misread, then save that line. Value left empty is worked out from the month’s trade price.
                    @unless ($bonusEditable) Bonus comes from the distributor’s bonus setting, not from these lines. @endunless
                    After each change the lines are checked against the file’s grand total again.
                </p>
                @foreach ($c['lines'] as $i => $l)
                    @php($f = 'line'.$l['id'])
                    <div class="flex flex-col gap-2 rounded-2xl bg-sunk p-3">
                        <span class="text-[12px] font-bold text-muted">Line {{ $i + 1 }} · {{ $l['name_in_file'] }}{{ $l['source_page'] ? ' · page '.$l['source_page'] : '' }}</span>
                        <form method="post" action="{{ route('imports.line.update', [$import, $l['id']]) }}" class="grid items-end gap-3 sm:grid-cols-4">
                            @csrf @method('put')
                            @include('imports::_line-fields', ['f' => $f, 'line' => $l])
                            <div class="col-span-full flex gap-2"><button class="btn btn-primary">Save</button><button type="button" class="btn" data-drawer-close>Cancel</button></div>
                        </form>
                        <form method="post" action="{{ route('imports.line.destroy', [$import, $l['id']]) }}" data-ajax data-confirm="Remove this line ({{ $l['product'] ?? $l['name_in_file'] }}, {{ fmt_num($l['units']) }} units) from {{ $c['name'] }}? It stays in the PDF and the activity log, so it can be added back.">
                            @csrf @method('delete')
                            <button class="btn btn-sm">Remove</button>
                        </form>
                    </div>
                @endforeach

                <div class="flex flex-col gap-2 rounded-2xl border border-dashed border-line p-3">
                    <span class="text-[12px] font-bold text-muted">Add a line the machine missed</span>
                    <form method="post" action="{{ route('imports.line.store', [$import, $c['index']]) }}" class="grid items-end gap-3 sm:grid-cols-4">
                        @csrf
                        @include('imports::_line-fields', ['f' => 'new-line', 'line' => null])
                        <div class="col-span-full"><button class="btn btn-primary">Add line</button></div>
                    </form>
                </div>
            </div>
        </details>
    @endif

    {{-- The PDF itself, at this customer's page, to check the figures against --}}
    <div class="flex flex-col gap-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="m-0 text-[15px] font-extrabold">In the PDF</h3>
            @if ($hasFile)
            <span class="flex flex-wrap items-center gap-2 text-[13px] text-muted">
                {{ $page ? 'Page '.$page.' of '.$import->original_name : 'Couldn’t find this customer in the file’s text; showing page 1. Use Ctrl+F in the PDF.' }}
                <a href="{{ route('imports.view', $import) }}#page={{ $page ?? 1 }}" target="_blank" rel="noopener" class="btn btn-sm"><x-icon name="file" :size="16" /> Open in a new tab</a>
            </span>
            @endif
        </div>
        @if ($hasFile && $bands)
            {{-- Just this customer's part of the page (on a product grid, the column headings first). --}}
            <div class="flex flex-col overflow-x-auto rounded-2xl border border-line bg-surface p-2">
                @for ($b = 0; $b < $bands; $b++)
                    <img src="{{ route('imports.customer.image', [$import, $c['index'], $b]) }}?page={{ $page }}" alt="{{ $b === 0 && $bands > 1 ? 'Column headings' : $c['name'] }} as printed on page {{ $page }} of the PDF" class="block h-auto w-full max-w-none min-w-[900px] {{ $b > 0 ? 'border-t border-dashed border-line' : '' }}" loading="lazy">
                @endfor
            </div>
            <details>
                <summary class="cursor-pointer text-[13px] font-semibold text-muted">Show the whole page</summary>
                <iframe src="{{ $pdf }}" loading="lazy" title="{{ $import->original_name }}, page {{ $page ?? 1 }}" class="mt-2 h-[70vh] min-h-[420px] w-full rounded-2xl border border-line bg-sunk"></iframe>
            </details>
        @elseif ($hasFile)
        <iframe src="{{ $pdf }}" title="{{ $import->original_name }}, page {{ $page ?? 1 }}" class="h-[70vh] min-h-[420px] w-full rounded-2xl border border-line bg-sunk"></iframe>
        @else
            <x-empty>The PDF for this import is no longer stored, so it can’t be shown here.</x-empty>
        @endif
    </div>
</section>
</body>
</html>
