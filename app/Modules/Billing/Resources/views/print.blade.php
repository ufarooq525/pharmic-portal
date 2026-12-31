@php
    $dummy = $dummy ?? false;
    $title = $dummy ? 'Dummy Invoice' : $invoice->kind->label();
    $printedLines = $printedLines ?? $invoice->lines;
    $amounts = $amounts ?? $invoice;
    $isTransfer = ! $dummy && $invoice->isTransferOut();
    $isReturn = ! $dummy && $invoice->kind === \App\Modules\Billing\Enums\InvoiceKind::ReturnInvoice;
    $discounted = (float) $amounts->discount_amount != 0;
    // Always print the Discount column (0.00 when none), as on the usual trade invoice. Transfers carry no price.
    $sharedDiscount = \App\Modules\Billing\Support\LineDiscount::shared($printedLines, (float) $invoice->discount_percent);
    // The header names the rep. Name it on each line only when the lines are credited to different reps.
    $repPerLine = ! $dummy && $printedLines->map(fn ($line) => $line->rep_source ? $line->creditedRep?->name : null)->filter()->unique()->count() > 1;
@endphp
<!doctype html>
<html lang="en">
<head>
    @include('partials.icons')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} {{ $invoice->number }} · {{ $seller['name'] }}</title>
    <meta name="robots" content="noindex, nofollow, noarchive">
    @if($pdf ?? false)
        @include('pdf.style')
        @include('billing::_pdf')
    @else
        @include('billing::_paper')
        <script src="{{ asset('document-share.js') }}" defer></script>
    @endif
</head>
<body>
    @unless($pdf ?? false)
    <div class="toolbar" role="group" aria-label="Invoice actions"><button type="button" onclick="window.print()">Print</button> <x-pdf-actions :url="request()->fullUrl()" /></div>
    @endunless
    <main class="paper invoice {{ $printedLines->count() <= 6 && mb_strlen(($seller['warranty'] ?? '').($seller['footer'] ?? '')) < 1200 ? 'short' : '' }}">
        <header class="brand">
            <div class="logo">@if ($logo)<img src="{{ $logo }}" alt="{{ $seller['name'] }}">@else Archived logo unavailable @endif</div>
            <div class="name">
                <h1>{{ $seller['name'] }}</h1>
                <p>{{ $seller['address'] }}</p>
                <p>{{ $seller['phone'] }}</p>
            </div>
            <div class="right">
                @if ($seller['ntn'])<p>NTN {{ $seller['ntn'] }}</p>@endif
                @if ($seller['strn'])<p>STRN {{ $seller['strn'] }}</p>@endif
            </div>
        </header>
        <div class="document">
            <div>@include('billing::_barcode', ['number' => $invoice->number])<small>{{ $invoice->number }}</small></div>
            <h2>{{ $title }}</h2>
            <b class="right">{{ $dummy ? 'Reference only' : $invoice->status->label() }}</b>
        </div>
        <section class="parties">
            <div>
                @if ($isTransfer)
                    <b>Stock transferred out. No account, no ledger, no tax.</b>
                    <p>{{ $invoice->note ?? $invoice->creditNoteFor?->note }}</p>
                @else
                    <span class="label">Bill to @if ($buyerCode) · {{ $buyerCode }} @endif</span>
                    <p><strong>{{ $dummy ? $invoice->bill_to : $invoice->billTo() }}</strong></p>
                    @if ($buyerPhone)<p>Phone {{ $buyerPhone }}</p>@endif
                    @unless ($dummy)<p>Medical rep · {{ $invoice->repLabel() }}</p>@endunless
                @endif
            </div>
            <div class="right">
                <strong>{{ $invoice->number }}</strong>
                <p>{{ $title }} date {{ ($invoice->issued_on ?? $invoice->issued_at)?->format('d-m-Y') }}</p>
                <small>Created {{ fmt_timestamp($invoice->created_at) }}</small>
                @if ($invoice->reference)<p>Reference {{ $invoice->reference }}</p>@endif
                @unless ($dummy)
                @if ($invoice->replaces)<p>Replaces {{ $invoice->replaces->number }}</p>@endif
                @if ($invoice->replacement)<p>Replaced by {{ $invoice->replacement->number }}</p>@endif
                @if ($invoice->creditNote)<p>Cancelled by {{ $invoice->creditNote->number }}</p>@endif
                @if ($invoice->creditNoteFor)<p>Reverses {{ $invoice->creditNoteFor->number }} · {{ $invoice->cancel_reason }}</p>@endif
                @endunless
            </div>
        </section>
        <table>
            <thead>
                <tr>
                    <th scope="col" class="item">{{ $dummy ? 'Dummy invoice · Product' : 'Product' }}</th>
                    <th scope="col">TP</th><th scope="col">Units</th><th scope="col">Bonus</th>
                    <th scope="col">Gross</th>
                    @unless ($isTransfer && ! $discounted)<th scope="col">Discount @if ($sharedDiscount !== null)<small>{{ fmt_pct($sharedDiscount, 2) }}</small>@endif</th>@endunless
                    @unless ($isTransfer)
                        <th scope="col">Sales tax</th><th scope="col">WHT</th>
                    @endunless
                    <th scope="col">Amount (Rs)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($printedLines as $line)
                    <tr>
                        <td class="item"><b>{{ $loop->iteration }}. {{ $line->product_name }}</b>
                            @if (filled($line->batch_number ?? null))<small>Batch {{ $line->batch_number }}</small>@endif
                            @if (!empty($line->expiry_date))<small>Expiry {{ \Carbon\CarbonImmutable::parse($line->expiry_date)->format('d-m-Y') }}</small>@endif
                            @if (! $line->units && $line->bonus)<small>Bonus item</small>@endif
                            @if ($repPerLine && $line->rep_source && $invoice->customer)<small>{{ $line->creditedRep?->name ?? 'No medical rep' }}</small>@endif
                        </td>
                        <td data-title="TP">{{ fmt_price($line->rate) }}</td>
                        <td data-title="Units">{{ fmt_num($line->units) }}</td>
                        <td data-title="Bonus">{{ fmt_num($line->bonus) }}
                            @if ($line->bonus && $line->bonus_price)<small>@ {{ fmt_price($line->bonus_price) }}</small>@endif
                        </td>
                        <td data-title="Gross">{{ fmt_price($line->value + $line->discount_amount) }}</td>
                        @unless ($isTransfer && ! $discounted)<td data-title="Discount">{{ fmt_price($line->discount_amount) }}@if ($sharedDiscount === null)<small>{{ fmt_pct($line->discount_percent ?? $invoice->discount_percent, 2) }}</small>@endif</td>@endunless
                        @unless ($isTransfer)
                            <td data-title="Sales tax">{{ fmt_num($line->sales_tax, 2) }}@if ((float) $line->sales_tax_rate)<small>{{ fmt_pct($line->sales_tax_rate, 2) }}</small>@endif</td>
                            <td data-title="WHT">{{ fmt_num($line->withholding_tax, 2) }}@if ((float) $line->withholding_tax_rate)<small>{{ fmt_pct($line->withholding_tax_rate, 2) }}</small>@endif</td>
                        @endunless
                        <td data-title="Amount"><b>{{ fmt_num($line->total, 2) }}</b></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <section class="summary">
            <div>
                <b>{{ $printedLines->count() }} {{ Str::plural('item', $printedLines->count()) }} · {{ fmt_num($amounts->units) }} units · {{ fmt_num($amounts->bonus) }} bonus</b>
                <p>Total packs {{ fmt_num($amounts->units + $amounts->bonus) }}</p>
                @if ($invoice->note && ! $isTransfer)<p>{{ $invoice->note }}</p>@endif
                @if ($isReturn)<p>Goods returned. These amounts reduce the balance due.</p>@endif
            </div>
            <div class="amounts">
                @unless ($isTransfer)
                    @if ($discounted)
                        <p>Gross amount <span>{{ fmt_rs($amounts->value + $amounts->discount_amount, 2) }}</span></p>
                        <p>TP discount{{ $sharedDiscount !== null ? ' ('.fmt_pct($sharedDiscount, 2).')' : '' }} <span>{{ fmt_rs(-$amounts->discount_amount, 2) }}</span></p>
                    @endif
                    <p>Product value <span>{{ fmt_rs($amounts->value, 2) }}</span></p>
                    <p>Sales tax <span>{{ fmt_rs($amounts->sales_tax, 2) }}</span></p>
                    <p>Withholding tax <span>{{ fmt_rs($amounts->withholding_tax, 2) }}</span></p>
                @endunless
                <p class="grand">Total <span>{{ fmt_rs($invoice->total, 2) }}</span></p>
                <b>{{ amount_in_words($invoice->total) }}</b>
                @can('ledger.view')
                    @if (!$dummy && !$isTransfer && !$invoice->isCreditNote() && isset($seller['balance_at_issue']))
                        <div class="issue-balance">
                            <p class="label">Account at issue</p>
                            @foreach (['previous' => 'Previous balance', 'closing' => 'Net balance'] as $key => $label)
                                @php
                                    $balance = $seller['balance_at_issue'][$key];
                                @endphp
                                <p>{{ $label }} <span>{{ fmt_rs(abs($balance), 2) }}{{ $balance < 0 ? ' in advance' : '' }}</span></p>
                            @endforeach
                        </div>
                    @endif
                @endcan
            </div>
        </section>
        <footer>
            @if (! $dummy && ! empty($seller['warranty']) && ! $invoice->isCreditNote())
                <b>Warranty</b>
                <p class="terms">{{ $seller['warranty'] }}</p>
            @endif
            @if (! empty($seller['footer']))<p class="terms">{{ $seller['footer'] }}</p>@endif
            <small>Prepared by {{ $dummy ? $seller['prepared_by'] : $invoice->issuedBy?->name }}</small>
            @if ($dummy)
                <p><b>DUMMY INVOICE · For reference only. No payment due.</b></p>
            @else
            <div class="signatures">
                <span>{{ $isTransfer ? 'Approved by' : 'Received by' }}</span>
                <span>{{ $seller['signatory'] ?? '' }}<small>For {{ $seller['name'] }}</small></span>
            </div>
            @endif
        </footer>
    </main>
</body>
</html>
