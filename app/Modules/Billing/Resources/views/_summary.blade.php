@php
    $amounts = $preview['totals'];
    use App\Modules\Billing\Enums\InvoiceKind;

    $invoiceKind = InvoiceKind::from($preview['kind']);
    $isReturn = $invoiceKind === InvoiceKind::ReturnInvoice;
    $document = mb_strtolower($invoiceKind->label());
@endphp
<div data-invoice-review class="grid gap-3">
    <div class="bill-recipient">
        <strong>{{ $preview['to'] }}</strong>
        <small>{{ $preview['date'] }} · {{ fmt_num(abs($amounts['units'])) }} paid + {{ fmt_num(abs($amounts['bonus'])) }} free</small>
    </div>
    <dl class="bill-prices">
        <div><dt>Products</dt><dd>{{ fmt_rs($amounts['value'], 2) }}</dd></div>
        <div><dt>Sales tax</dt><dd>{{ fmt_rs($amounts['sales_tax'], 2) }}</dd></div>
        <div><dt>Withholding tax</dt><dd>{{ fmt_rs($amounts['withholding_tax'], 2) }}</dd></div>
        <div><dt>Total</dt><dd>{{ fmt_rs($amounts['total'], 2) }}</dd></div>
    </dl>
    <button type="submit" name="action" value="issue" class="btn btn-primary" data-busy-label="Issuing…"
        data-confirm="Issue this {{ $document }} for {{ fmt_rs($amounts['total'], 2) }}? {{ $preview['to'] }} · {{ $preview['date'] }}. {{ $isReturn ? 'Stock will increase and the balance will decrease.' : 'Stock will decrease and the balance will increase.' }} Corrections require a credit note.">
        Issue {{ $document }}
    </button>
</div>
