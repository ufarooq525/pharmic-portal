{{--
    The last row of a lines table: add a line the machine missed. With $customers (the All lines tab) it
    starts with a customer to add it to; otherwise $customerIndex says whose lines these are.
    Needs: $import, $products, $bonusEditable, $lead; and $customers or $customerIndex.
--}}
@php($f = 'new-line')
<tr class="bg-sunk">
    @isset($customers)
        <td class="min-w-[200px]">
            <label for="{{ $f }}-customer" class="sr-only">Customer for the new line</label>
            <select id="{{ $f }}-customer" name="customer" form="{{ $f }}" required class="field min-h-9 py-1 text-[13px]">
                <option value="">Customer…</option>
                @foreach ($customers as $cust)
                    <option value="{{ $cust['index'] }}">{{ $cust['name'] }}{{ $cust['code'] ? ' · '.$cust['code'] : '' }}</option>
                @endforeach
            </select>
        </td>
    @endisset
    <td class="text-[13px] font-semibold text-muted">{{ $lead }}</td>
    <td class="min-w-[180px]">
        <label for="{{ $f }}-product" class="sr-only">Product of the new line</label>
        <select id="{{ $f }}-product" name="product_id" form="{{ $f }}" required class="field min-h-9 py-1 text-[13px]">
            <option value="">Choose a product…</option>
            @foreach ($products as $p)
                <option value="{{ $p->id }}">{{ $p->name }}</option>
            @endforeach
        </select>
    </td>
    <td class="r">
        <label for="{{ $f }}-units" class="sr-only">Units of the new line</label>
        <input id="{{ $f }}-units" name="units" form="{{ $f }}" type="number" step="0.01" required class="field num min-h-9 w-24 py-1 text-right text-[13px]">
    </td>
    <td class="r">
        @if ($bonusEditable)
            <label for="{{ $f }}-bonus" class="sr-only">Bonus of the new line</label>
            <input id="{{ $f }}-bonus" name="bonus" form="{{ $f }}" type="number" step="0.01" class="field num min-h-9 w-20 py-1 text-right text-[13px]">
        @else
            <span class="text-muted">–</span>
        @endif
    </td>
    <td class="r">
        <label for="{{ $f }}-value" class="sr-only">Value of the new line</label>
        <input id="{{ $f }}-value" name="value" form="{{ $f }}" type="number" step="0.01" placeholder="From the rate" class="field num min-h-9 w-28 py-1 text-right text-[13px]">
    </td>
    <td class="sticky-end text-right">
        <form id="{{ $f }}" method="post" action="{{ isset($customers) ? route('imports.line.store.any', $import) : route('imports.line.store', [$import, $customerIndex]) }}" data-ajax>
            @csrf
            <button class="btn btn-sm">Add line</button>
        </form>
    </td>
</tr>
