{{-- One product line on the new-invoice form. A blank discount % uses the "all lines" % in the bill summary. $i is the row index, or "__i__" in the template the "Add line" button copies. $noBonus hides bonus and bonus price (a transfer out has none). Bonus is free unless a bonus price is entered. --}}
@php($noBonus = $noBonus ?? false)
<tr data-row>
    <td>
        <label for="l-{{ $i }}-p">Product{{ is_int($i) ? ', line '.($i + 1) : '' }}</label>
        <select id="l-{{ $i }}-p" name="lines[{{ $i }}][product_id]" class="field min-h-10 py-1.5" data-search>
            <option value="">Choose a product…</option>
            @foreach ($products as $p)
                <option value="{{ $p->id }}" @selected((string) ($line['product_id'] ?? '') === (string) $p->id)>{{ $p->name }} · {{ $p->code }}</option>
            @endforeach
        </select>
        @if ($dummy ?? false)
            <div class="mt-2 flex items-center gap-2">
                <span class="text-xs font-bold text-muted">TP (Rs)</span>
                <input id="l-{{ $i }}-tp" name="lines[{{ $i }}][trade_price]" aria-label="Trade price{{ is_int($i) ? ' for line '.($i + 1) : '' }}" type="number" min="0" max="10000000" step="0.01" inputmode="decimal" value="{{ $line['trade_price'] ?? '' }}" class="field num min-h-10 min-w-0 flex-1 py-1.5 text-right" placeholder="Dated price">
            </div>
        @endif
        <small class="block mt-1 text-muted" data-last-sale>{{ $preview['history'][$line['product_id'] ?? ''] ?? '' }}</small>
        <details class="mt-1" data-batch data-account-only @if ($noBonus) hidden @endif
            @if (filled($line['batch_number'] ?? null) || filled($line['expiry_date'] ?? null) || $errors->has("lines.$i.batch_number") || $errors->has("lines.$i.expiry_date")) open @endif>
            <summary class="cursor-pointer py-1 text-xs font-semibold">Batch &amp; expiry</summary>
            <div class="mt-1 grid gap-2">
                <div>
                    <label for="l-{{ $i }}-batch" class="block text-xs">Batch number</label>
                    <input id="l-{{ $i }}-batch" class="field min-w-0" name="lines[{{ $i }}][batch_number]" value="{{ $line['batch_number'] ?? '' }}" maxlength="50" placeholder="Earliest expiry in stock" @if (filled($line['product_id'] ?? null)) list="batches-{{ $line['product_id'] }}" @endif autocomplete="off" @disabled($noBonus)>
                    <small class="block text-muted">More than this batch holds continues from the next earliest expiry, on its own line.</small>
                    @error("lines.$i.batch_number")<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label for="l-{{ $i }}-expiry" class="block text-xs">Expiry date</label>
                    <input id="l-{{ $i }}-expiry" class="field min-w-0" name="lines[{{ $i }}][expiry_date]" type="date" value="{{ $line['expiry_date'] ?? '' }}" @disabled($noBonus)>
                    @error("lines.$i.expiry_date")<span class="field-error">{{ $message }}</span>@enderror
                </div>
            </div>
        </details>
        {{-- This line's own problem, under the product (the same words as the summary at the top) --}}
        @if (is_int($i) && ($lineError = $errors->first("lines.$i.product_id") ?: $errors->first("lines.$i.units") ?: $errors->first("lines.$i.bonus") ?: $errors->first("lines.$i.trade_price") ?: $errors->first("lines.$i.bonus_price") ?: $errors->first("lines.$i.discount_percent")))
            <p class="field-error mt-1.5" id="l-{{ $i }}-error" data-line-error>{{ $lineError }}</p>
        @endif
    </td>
    <td>
        <label for="l-{{ $i }}-u">Units</label>
        <input id="l-{{ $i }}-u" name="lines[{{ $i }}][units]" type="number" min="0" step="1" inputmode="numeric" value="{{ $line['units'] ?? '' }}" class="field num min-h-10 py-1.5 text-right" placeholder="0" @if (is_int($i) && $errors->has("lines.$i.units")) aria-invalid="true" aria-describedby="l-{{ $i }}-error" @endif>
    </td>
    <td data-account-only @if ($noBonus) hidden @endif>
        <label for="l-{{ $i }}-b">Bonus</label>
        <input id="l-{{ $i }}-b" name="lines[{{ $i }}][bonus]" type="number" min="0" step="1" inputmode="numeric" value="{{ $line['bonus'] ?? '' }}" @disabled($noBonus) class="field num min-h-10 py-1.5 text-right" placeholder="0">
    </td>
    <td data-account-only @if ($noBonus) hidden @endif>
        <label for="l-{{ $i }}-bp">Bonus price</label>
        <input id="l-{{ $i }}-bp" name="lines[{{ $i }}][bonus_price]" type="number" min="0" step="0.01" inputmode="decimal" value="{{ $line['bonus_price'] ?? '' }}" @disabled($noBonus) class="field num min-h-10 py-1.5 text-right" placeholder="Free">
    </td>
    <td data-account-only @if ($noBonus) hidden @endif>
        <label for="l-{{ $i }}-d">Discount %</label>
        <input id="l-{{ $i }}-d" name="lines[{{ $i }}][discount_percent]" type="number" min="0" max="100" step="0.01" inputmode="decimal" value="{{ $line['discount_percent'] ?? '' }}" @disabled($noBonus) class="field num min-h-10 py-1.5 text-right" placeholder="Default" data-line-discount>
    </td>
    <td class="text-right">
        <button type="button" class="icon-btn" data-remove-row aria-label="Remove this line" title="Remove this line"><x-icon name="x" :size="16" /></button>
    </td>
</tr>
