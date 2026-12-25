@php
    use App\Modules\Billing\Enums\InvoiceKind;

    $amounts = $preview['totals'];
    $invoiceKind = InvoiceKind::from($preview['kind']);
    $transfer = $invoiceKind === InvoiceKind::TransferOut;
    $isReturn = $invoiceKind === InvoiceKind::ReturnInvoice;
    $document = mb_strtolower($invoiceKind->label());
@endphp
<div data-invoice-review class="grid gap-3">
    <div class="bill-recipient">
        <strong>{{ $preview['to'] }}</strong>
        <small>{{ $preview['date'] }} · {{ fmt_num(abs($amounts['units'])) }} {{ $transfer ? 'units transferred' : (($preview['dummy'] ?? false) ? 'units + ' : 'paid + ').fmt_num(abs($amounts['bonus'])).' '.(collect($preview['lines'])->contains(fn ($line) => $line['bonus_price'] > 0) ? 'bonus' : 'free') }}</small>
    </div>
    <dl class="bill-prices">
        @if ($amounts['discount_amount'] ?? 0)
            @include('billing::_discount', ['percent' => \App\Modules\Billing\Support\LineDiscount::shared($preview['lines'], (float) ($preview['discount_percent'] ?? 0)), 'discount' => $amounts['discount_amount'], 'value' => $amounts['value']])
        @else
            <div><dt>Products</dt><dd>{{ fmt_rs($amounts['value'], 2) }}</dd></div>
        @endif
        <div><dt>Sales tax</dt><dd>{{ fmt_rs($amounts['sales_tax'], 2) }}</dd></div>
        <div><dt>Withholding tax</dt><dd>{{ fmt_rs($amounts['withholding_tax'], 2) }}</dd></div>
        <div><dt>Total</dt><dd>{{ fmt_rs($amounts['total'], 2) }}</dd></div>
    </dl>
    @unless ($transfer || ($preview['dummy'] ?? false))
        @if (collect($preview['lines'])->contains('rep_source', 'product'))
            <div class="grid gap-1 border-t border-line pt-3 text-sm">
                <b>Sales credit</b>
                @foreach (collect($preview['lines'])->groupBy('credited_rep_id') as $group)
                    <span class="flex justify-between gap-2 @if (! $group->first()['credited_rep_id']) text-warn @endif">
                        {{ $group->first()['rep_name'] }} <b>{{ fmt_num($group->sum('units')) }} units</b>
                    </span>
                @endforeach
            </div>
        @endif
        @if (! $preview['hasRep'])
            <span class="text-sm text-warn">No medical rep · No incentive</span>
        @elseif (auth()->user()->can('payroll.view') && auth()->user()->visibleDistributorIds() === null)
            <div class="flex justify-between text-sm"><span>MR incentive</span><b>{{ fmt_rs($preview['incentive'], 2) }}</b></div>
        @endif
    @endunless
    @if ($preview['dummy'] ?? false)
        <button type="submit" name="action" value="issue" class="btn btn-primary" data-busy-label="Saving…">Save dummy invoice</button>
    @elseif ($original = $preview['original'] ?? null)
        <div class="rounded-xl p-3 bg-sunk text-sm">
            <p>Original {{ $original['number'] }} · {{ fmt_rs($original['total'], 2) }}</p>
            <b>Balance change {{ fmt_rs($amounts['total'] - $original['total'], 2) }}</b>
        </div>
        <button type="submit" name="action" value="issue" class="btn btn-primary" data-busy-label="Replacing…"
            data-confirm="Reverse {{ $original['number'] }} with a credit note and issue its replacement for {{ fmt_rs($amounts['total'], 2) }}? Balance change {{ fmt_rs($amounts['total'] - $original['total'], 2) }}.">Replace invoice</button>
    @else
    <button type="submit" name="action" value="issue" class="btn btn-primary" data-busy-label="Issuing…"
        data-confirm="Issue this {{ $document }} for {{ fmt_rs($amounts['total'], 2) }}? {{ $preview['to'] }} · {{ $preview['date'] }}. {{ $transfer ? 'Stock will decrease. No ledger entry.' : ($isReturn ? 'Stock will increase and the balance will decrease.' : 'Stock will decrease and the balance will increase.') }} Corrections require a credit note.">
        Issue {{ $document }}
    </button>
    @endif
</div>
