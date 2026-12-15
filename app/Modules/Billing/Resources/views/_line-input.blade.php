{{-- One product line on the new-invoice form. $i is the row index, or "__i__" in the template the "Add line" button copies. $noBonus hides bonus and bonus price (a transfer out has none). Bonus is free unless a bonus price is entered. --}}
@php($noBonus = $noBonus ?? false)
<tr data-row>
    <td class="min-w-[220px]">
        <label for="l-{{ $i }}-p" class="sr-only">Product, line {{ is_int($i) ? $i + 1 : '' }}</label>
        <select id="l-{{ $i }}-p" name="lines[{{ $i }}][product_id]" class="field min-h-10 py-1.5" data-search>
            <option value="">Choose a product…</option>
            @foreach ($products as $p)
                <option value="{{ $p->id }}" data-tp="{{ (float) ($p->currentRate?->trade_price ?? 0) }}" @selected((string) ($line['product_id'] ?? '') === (string) $p->id)>{{ $p->name }}{{ $p->currentRate ? ' · TP '.fmt_price($p->currentRate->trade_price) : ' · no price yet' }}</option>
            @endforeach
        </select>
        {{-- This line's own problem, under the product (the same words as the summary at the top) --}}
        @if (is_int($i) && ($lineError = $errors->first("lines.$i.product_id") ?: $errors->first("lines.$i.units") ?: $errors->first("lines.$i.bonus") ?: $errors->first("lines.$i.bonus_price")))
            <p class="field-error mt-1.5" id="l-{{ $i }}-error" data-line-error>{{ $lineError }}</p>
        @endif
    </td>
    <td class="w-32">
        <label for="l-{{ $i }}-u" class="sr-only">Units</label>
        <input id="l-{{ $i }}-u" name="lines[{{ $i }}][units]" type="number" min="0" step="1" inputmode="numeric" value="{{ $line['units'] ?? '' }}" class="field num min-h-10 py-1.5 text-right" placeholder="0" @if (is_int($i) && $errors->has("lines.$i.units")) aria-invalid="true" aria-describedby="l-{{ $i }}-error" @endif>
    </td>
    <td class="w-32" data-account-only @if ($noBonus) hidden @endif>
        <label for="l-{{ $i }}-b" class="sr-only">Bonus units</label>
        <input id="l-{{ $i }}-b" name="lines[{{ $i }}][bonus]" type="number" min="0" step="1" inputmode="numeric" value="{{ $line['bonus'] ?? '' }}" @disabled($noBonus) class="field num min-h-10 py-1.5 text-right" placeholder="0">
    </td>
    <td class="w-36" data-account-only @if ($noBonus) hidden @endif>
        <label for="l-{{ $i }}-bp" class="sr-only">Price per bonus unit (blank = free)</label>
        <input id="l-{{ $i }}-bp" name="lines[{{ $i }}][bonus_price]" type="number" min="0" step="0.01" inputmode="decimal" value="{{ $line['bonus_price'] ?? '' }}" @disabled($noBonus) class="field num min-h-10 py-1.5 text-right" placeholder="Free">
    </td>
    <td class="w-12 text-right">
        <button type="button" class="icon-btn" data-remove-row aria-label="Remove this line" title="Remove this line"><x-icon name="x" :size="16" /></button>
    </td>
</tr>
