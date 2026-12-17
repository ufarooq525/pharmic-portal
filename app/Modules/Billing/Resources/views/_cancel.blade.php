@if ($canCancel && $inv->status === \App\Modules\Billing\Enums\InvoiceStatus::Issued && ! $inv->isCreditNote())
    <a href="#cancel-{{ $inv->id }}" data-drawer="#cancel-{{ $inv->id }}" data-drawer-title="Cancel {{ $inv->number }}" class="link-btn text-bad">Cancel with credit note</a>
    <section id="cancel-{{ $inv->id }}" class="card text-left" aria-labelledby="cn-h-{{ $inv->id }}" data-drawer-source>
        <h2 id="cn-h-{{ $inv->id }}" class="card-title">Cancel {{ $inv->number }} with a credit note</h2>
        <p class="m-0 text-muted">A credit note reverses {{ $inv->number }} ({{ fmt_rs($inv->total, 2) }}){{ $inv->isTransferOut() ? '' : ' in the ledger' }} and undoes its stock movement{{ $inv->customer && $inv->distributor->is_direct ? ' and its sales' : '' }}. The {{ mb_strtolower($inv->kind->label()) }} stays on record, marked cancelled.</p>
        <form method="post" action="{{ route('invoices.cancel', $inv) }}" class="grid gap-4">
            @csrf
            <div class="flex flex-col gap-1.5">
                <label for="cn-reason-{{ $inv->id }}" class="label">Reason</label>
                <input id="cn-reason-{{ $inv->id }}" name="reason" required maxlength="255" class="field" placeholder="e.g. Wrong quantity">
            </div>
            <div class="flex gap-2">
                <button class="btn border-transparent bg-bad text-surface" data-busy-label="Cancelling…">Cancel {{ mb_strtolower($inv->kind->label()) }}</button>
                <button type="button" class="btn" data-drawer-close>Keep it</button>
            </div>
        </form>
    </section>
@endif
