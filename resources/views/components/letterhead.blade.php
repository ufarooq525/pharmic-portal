{{--
    The printed letterhead for invoices and payslips (M5). Company details come from Setup, Company
    settings (App\Support\Company), falling back to the COMPANY_* values in .env. A detail still missing
    prints as a marked placeholder. Nothing here is invented.
    The slot: the document's own heading on the right (type, number, date).
--}}
@php($c = \App\Support\Company::get())
<header class="letterhead flex flex-wrap items-start justify-between gap-4 border-b-2 border-ink pb-4">
    <div class="flex items-start gap-3.5">
        <img src="{{ $image ?? $c->logoUrl() }}" alt="{{ $c->name }} logo" class="h-16 w-auto max-w-[220px] object-contain">
        <div class="flex flex-col gap-0.5">
            <span class="text-[20px] font-extrabold leading-tight">{{ $c->name }}</span>
            <span>@if (filled($c->address)){{ $c->address }}@else<span class="placeholder">Company address</span>@endif</span>
            @if(!isset($image) || $c->phone || $c->ntn || $c->strn)
            <span class="flex flex-wrap gap-x-3">
                <span>Phone @if (filled($c->phone)){{ $c->phone }}@else<span class="placeholder">phone</span>@endif</span>
                <span>NTN @if (filled($c->ntn)){{ $c->ntn }}@else<span class="placeholder">NTN</span>@endif</span>
                <span>STRN @if (filled($c->strn)){{ $c->strn }}@else<span class="placeholder">STRN</span>@endif</span>
            </span>
            @endif
        </div>
    </div>
    <div class="flex flex-col items-end gap-1 text-right">{{ $slot }}</div>
</header>
