{{-- The fields of one line to correct or add: product, units, bonus, value. $line is null for a new line. --}}
<div class="flex flex-col gap-1.5">
    <label for="{{ $f }}-product" class="label">Product</label>
    <select id="{{ $f }}-product" name="product_id" required class="field">
        <option value="">Choose a product…</option>
        @foreach ($products as $p)
            <option value="{{ $p->id }}" @selected(($line['product_id'] ?? null) === $p->id)>{{ $p->name }}</option>
        @endforeach
    </select>
</div>
<div class="flex flex-col gap-1.5">
    <label for="{{ $f }}-units" class="label">Units</label>
    <input id="{{ $f }}-units" name="units" type="number" step="0.01" value="{{ $line['units'] ?? '' }}" required class="field">
</div>
<div class="flex flex-col gap-1.5">
    <label for="{{ $f }}-bonus" class="label">Bonus</label>
    @if ($bonusEditable)
        <input id="{{ $f }}-bonus" name="bonus" type="number" step="0.01" value="{{ $line['bonus_in_file'] ?? '' }}" class="field">
    @else
        {{-- Not from the file for this distributor: shown, kept as it is --}}
        <input id="{{ $f }}-bonus" type="text" value="{{ $line ? fmt_num($line['bonus']) : '–' }}" disabled class="field">
        @if ($line && $line['bonus_in_file'] !== null)<input type="hidden" name="bonus" value="{{ $line['bonus_in_file'] }}">@endif
    @endif
</div>
<div class="flex flex-col gap-1.5">
    <label for="{{ $f }}-value" class="label">Value, Rs</label>
    <input id="{{ $f }}-value" name="value" type="number" step="0.01" value="{{ $line['value_in_file'] ?? '' }}" placeholder="From the rate" class="field">
</div>
