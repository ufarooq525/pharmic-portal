{{--
    The printed letterhead for invoices and payslips (M5). Company details come from config/pharmic.php
    (.env: COMPANY_NAME, COMPANY_ADDRESS, COMPANY_PHONE, COMPANY_NTN, COMPANY_STRN, COMPANY_LOGO).
    Until the client provides them, each missing detail prints as a marked placeholder, so the layout
    can be approved now. Nothing here is invented.
    The slot: the document's own heading on the right (type, number, date).
--}}
@php($c = config('pharmic'))
<header class="letterhead flex flex-wrap items-start justify-between gap-4 border-b-2 border-ink pb-4">
    <div class="flex items-start gap-3.5">
        @if (! empty($c['logo']))
            <img src="{{ asset($c['logo']) }}" alt="{{ $c['company'] }} logo" class="h-14 w-auto">
        @else
            <span class="placeholder flex size-14 flex-none items-center justify-center text-center text-[11px] leading-tight">Logo</span>
        @endif
        <div class="flex flex-col gap-0.5">
            <span class="text-[20px] font-extrabold leading-tight">{{ $c['company'] }}</span>
            <span>@if (! empty($c['address'])){{ $c['address'] }}@else<span class="placeholder">Company address</span>@endif</span>
            <span class="flex flex-wrap gap-x-3">
                <span>Phone @if (! empty($c['phone'])){{ $c['phone'] }}@else<span class="placeholder">phone</span>@endif</span>
                <span>NTN @if (! empty($c['ntn'])){{ $c['ntn'] }}@else<span class="placeholder">NTN</span>@endif</span>
                <span>STRN @if (! empty($c['strn'])){{ $c['strn'] }}@else<span class="placeholder">STRN</span>@endif</span>
            </span>
        </div>
    </div>
    <div class="flex flex-col items-end gap-1 text-right">{{ $slot }}</div>
</header>
