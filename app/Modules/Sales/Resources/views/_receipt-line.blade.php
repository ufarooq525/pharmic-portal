<div data-row class="grid grid-cols-2 items-end gap-2 rounded-xl bg-sunk p-3">
    <label class="col-span-2 grid min-w-0 gap-1 text-sm">Product
        <select name="lines[{{ $i }}][product_id]" class="field" data-search data-required>
            <option value="">Choose a product</option>
            @foreach ($products as $product)
                <option value="{{ $product->id }}" @selected(($line['product_id'] ?? ($i === 0 ? request()->integer('product') : null)) == $product->id)>{{ $product->name }} · {{ $product->code }}</option>
            @endforeach
        </select>
    </label>
    <label class="grid min-w-0 gap-1 text-sm">Units received
        <input name="lines[{{ $i }}][units]" type="number" min="1" inputmode="numeric" step="1" data-required value="{{ $line['units'] ?? '' }}" class="field num">
    </label>
    <label class="grid min-w-0 gap-1 text-sm">Purchase rate (Rs)
        <input name="lines[{{ $i }}][unit_cost]" type="number" min="0" inputmode="decimal" placeholder="0.00" step="0.01" value="{{ $line['unit_cost'] ?? '' }}" class="field num">
    </label>
    <label class="grid min-w-0 gap-1 text-sm">Batch number
        <input name="lines[{{ $i }}][batch_number]" maxlength="50" value="{{ $line['batch_number'] ?? '' }}" class="field" placeholder="Optional">
    </label>
    <label class="grid min-w-0 gap-1 text-sm">Expiry date (optional)
        <input name="lines[{{ $i }}][expiry_date]" type="date" value="{{ $line['expiry_date'] ?? '' }}" class="field">
    </label>
    <button type="button" class="link-btn justify-self-start" data-remove-row>Remove product</button>
</div>
