@php
    $lines = $invoice->lines->map(fn ($line) => $line->toArray() + ['rep_name' => $line->rep_source ? ($line->creditedRep?->name ?? 'No medical rep') : null])->all();
    $totals = $invoice->only(['units', 'bonus', 'value', 'sales_tax', 'withholding_tax', 'total']);
    $title = $invoice->kind->label().' '.$invoice->number;
    $isReturn = $invoice->kind === \App\Modules\Billing\Enums\InvoiceKind::ReturnInvoice;
    $isTransfer = $invoice->isTransferOut();
@endphp
<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ \App\Support\Company::get()->name }}</title>
    <meta name="robots" content="noindex, nofollow, noarchive">
    @include('partials.view-transition-guard')
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff; } .card { box-shadow: none; padding: 0; } }</style>
</head>
<body class="mx-auto flex max-w-[1000px] flex-col gap-5 p-6">
    <div class="no-print flex gap-2">
        <button type="button" class="btn btn-primary" onclick="window.print()">Print / save as PDF</button>
    </div>
    <main class="card gap-5">
        <x-letterhead>
            <span class="label">{{ $invoice->kind->label() }}{{ $invoice->status === \App\Modules\Billing\Enums\InvoiceStatus::Cancelled ? ' · Cancelled' : '' }}</span>
            <span class="num text-[22px] font-extrabold">{{ $invoice->number }}</span>
            <span>{{ $invoice->kind->label() }} date {{ ($invoice->issued_on ?? $invoice->issued_at)?->format('d-m-Y') }}</span>
            <span class="text-muted">Created {{ fmt_timestamp($invoice->created_at) }}</span>
        </x-letterhead>
        <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
            @if ($isTransfer)
                <dt class="text-muted">Type</dt><dd class="m-0 font-bold">Stock transferred out. No account, no ledger, no tax.</dd>
                <dt class="text-muted">Comment</dt><dd class="m-0">{{ $invoice->note ?? $invoice->creditNoteFor?->note }}</dd>
            @else
                <dt class="text-muted">Bill to</dt><dd class="m-0 font-bold">{{ $invoice->billTo() }}</dd>
                <dt class="text-muted">Account</dt><dd class="m-0">{{ $invoice->customer ? ($invoice->distributor->is_direct ? 'Direct customer' : 'Customer of '.$invoice->distributor->name) : 'Distributor' }}</dd>
            @endif
            @unless ($isTransfer)
                <dt class="text-muted">Medical rep</dt><dd class="m-0">{{ $invoice->repLabel() }}</dd>
            @endunless
            @if ($invoice->reference)
                <dt class="text-muted">Reference</dt><dd class="m-0">{{ $invoice->reference }}</dd>
            @endif
            @if ($invoice->creditNote)
                <dt class="text-muted">Cancelled by</dt><dd class="m-0">{{ $invoice->creditNote->number }}</dd>
            @endif
            @if ($invoice->creditNoteFor)
                <dt class="text-muted">Reverses</dt><dd class="m-0">{{ $invoice->creditNoteFor->number }} · {{ $invoice->cancel_reason }}</dd>
            @endif
        </dl>
        @include('billing::_lines')
        <div class="flex flex-col items-end gap-1">
            {{-- The amount due exactly as charged (with paisa when there are any), so it matches the words below --}}
            <div class="text-[22px] font-extrabold">Total {{ fmt_rs($invoice->total, fmod((float) $invoice->total, 1) ? 2 : 0) }}</div>
            <div class="text-[13px]"><span class="text-muted">Amount in words:</span> <b>{{ amount_in_words($invoice->total) }}</b></div>
        </div>
        @if ($invoice->note && ! $isTransfer)
            <p class="m-0">{{ $invoice->note }}</p>
        @endif
        @if ($isTransfer)
            <p class="m-0 text-[13px] text-muted">Valued at trade price on the date. The units left stock; nothing was sold or charged.</p>
        @else
        <p class="m-0 text-[13px] text-muted">{{ $isReturn ? 'Goods returned; the amounts reduce what is owed.' : 'Bonus units are free unless a bonus price is shown under them.' }} Sales tax and withholding tax are worked out per product at the rate in force on the invoice date.</p>
        @endif
        @include('partials.print-footer', ['signatures' => $isTransfer ? ['Prepared by', 'Approved by'] : ['Prepared by', 'Received by']])
    </main>
</body>
</html>
