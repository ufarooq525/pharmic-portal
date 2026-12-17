{{--
    One line of a file, editable in its table row: product, units, bonus, value, then Save and Remove.
    The inputs sit in their own cells and belong to the row's form through the form attribute.
    Needs: $import, $l (a review line), $label (how screen readers name the line), $products, $bonusEditable.
--}}
@php($f = 'line-'.$l['id'])
<td class="min-w-[180px]">
    <label for="{{ $f }}-product" class="sr-only">Product of {{ $label }}</label>
    <select id="{{ $f }}-product" name="product_id" form="{{ $f }}" required class="field min-h-9 py-1 text-[13px] {{ $l['product_id'] ? '' : 'border-bad' }}">
        <option value="">Choose a product…</option>
        @foreach ($products as $p)
            <option value="{{ $p->id }}" @selected($l['product_id'] === $p->id)>{{ $p->name }}</option>
        @endforeach
    </select>
</td>
<td class="r">
    <label for="{{ $f }}-units" class="sr-only">Units of {{ $label }}</label>
    <input id="{{ $f }}-units" name="units" form="{{ $f }}" type="number" step="0.01" value="{{ $l['units'] }}" required class="field num min-h-9 w-24 py-1 text-right text-[13px]">
</td>
<td class="r">
    @if ($bonusEditable)
        <label for="{{ $f }}-bonus" class="sr-only">Bonus of {{ $label }}</label>
        <input id="{{ $f }}-bonus" name="bonus" form="{{ $f }}" type="number" step="0.01" value="{{ $l['bonus_in_file'] }}" class="field num min-h-9 w-20 py-1 text-right text-[13px]">
    @else
        {{-- Not from the file for this distributor: shown, kept as it is --}}
        {{ fmt_num($l['bonus']) }}@if ($l['bonus_estimated'] ?? false)<span class="ml-1 text-[11px] font-bold text-muted">est.</span>@endif
        @if ($l['bonus_in_file'] !== null)<input type="hidden" name="bonus" form="{{ $f }}" value="{{ $l['bonus_in_file'] }}">@endif
    @endif
</td>
<td class="r">
    <label for="{{ $f }}-value" class="sr-only">Value of {{ $label }}</label>
    <input id="{{ $f }}-value" name="value" form="{{ $f }}" type="number" step="0.01" value="{{ $l['value_in_file'] }}" placeholder="{{ fmt_price($l['value']) }}" title="Empty: worked out from the month’s trade price" class="field num min-h-9 w-28 py-1 text-right text-[13px]">
    <small class="block text-muted">Net after 10% {{ fmt_price($l['net']) }}</small>
</td>
<td class="sticky-end whitespace-nowrap text-right">
    <form id="{{ $f }}" method="post" action="{{ route('imports.line.update', [$import, $l['id']]) }}" data-ajax class="inline">
        @csrf @method('put')
        <button class="btn btn-sm" aria-label="Save {{ $label }}">Save</button>
    </form>
    <form method="post" action="{{ route('imports.line.destroy', [$import, $l['id']]) }}" data-ajax class="inline"
          data-confirm="Remove {{ $label }} ({{ $l['product'] ?? $l['name_in_file'] }}, {{ fmt_num($l['units']) }} units)? It stays in the PDF and the activity log, so it can be added back.">
        @csrf @method('delete')
        <button class="btn btn-sm" aria-label="Remove {{ $label }}">Remove</button>
    </form>
</td>
