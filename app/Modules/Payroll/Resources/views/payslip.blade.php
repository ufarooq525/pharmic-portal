@php($rep = $row['rep'])
<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payslip {{ $rep->name }} · {{ $period->format('F Y') }}</title>
    <meta name="robots" content="noindex, nofollow, noarchive">
    @include('partials.view-transition-guard')
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff; } .card { box-shadow: none; padding: 0; } }</style>
</head>
<body class="mx-auto flex max-w-[800px] flex-col gap-5 p-6">
    <div class="no-print"><button type="button" class="btn btn-primary" onclick="window.print()">Print / save as PDF</button></div>
    {{-- #payslip also opens in the payroll page's drawer (no new tab); the first heading becomes the drawer title. --}}
    <main id="payslip" class="card gap-5">
        <h2 class="sr-only">Payslip · {{ $rep->name }} · {{ $period->format('F Y') }}</h2>
        <div class="drawer-only">
            <a href="{{ request()->fullUrl() }}" target="_blank" rel="noopener" class="btn btn-primary btn-sm">Print / save as PDF</a>
        </div>
        <x-letterhead>
            <span class="label">Payslip · {{ $period->format('F Y') }}</span>
            <span class="text-[18px] font-extrabold">{{ $rep->name }}</span>
            <span class="text-muted">Medical rep · {{ $rep->territory->name }}</span>
        </x-letterhead>
        <table class="data">
            <tbody>
            <tr><td>Base salary</td><td class="r">@if ((float) $row['base']){{ fmt_num($row['base']) }}@else<span class="font-sans text-muted">Not set up</span>@endif</td></tr>
            <tr><td>Incentive on {{ fmt_rs($row['sales']) }} invoiced (Ex-FP)</td><td class="r">{{ fmt_num($row['incentive']) }}</td></tr>
            @if ($row['allowance'])<tr><td>Allowance</td><td class="r">{{ fmt_num($row['allowance']) }}</td></tr>@endif
            @if ($row['deductions'])<tr><td>Deductions</td><td class="r">−{{ fmt_num($row['deductions']) }}</td></tr>@endif
            </tbody>
            <tfoot><tr><td>Net pay</td><td class="r">@if ((float) $row['base']){{ fmt_rs($row['net'], fmod((float) $row['net'], 1) ? 2 : 0) }}@else<span class="font-sans">Set up the base salary first</span>@endif</td></tr></tfoot>
        </table>
        @if ((float) $row['base'])
            <p class="m-0 text-right text-[13px]"><span class="text-muted">Net pay in words:</span> <b>{{ amount_in_words($row['net']) }}</b></p>
        @endif
        @if ($row['note'])<p class="m-0 text-muted">{{ $row['note'] }}</p>@endif

        @if ($breakdown)
            <h2 class="card-title">Incentive by invoice account</h2>
            <table class="data">
                <thead><tr><th scope="col">Billed to</th><th scope="col" class="r">Units</th><th scope="col" class="r">Sales Ex-FP</th><th scope="col" class="r">Incentive</th></tr></thead>
                <tbody>
                @foreach ($breakdown as $b)
                    <tr>
                        <td>{{ $b->name }}<span class="block text-[13px] text-muted">{{ $b->area }}</span></td>
                        <td class="r">{{ fmt_num($b->units) }}</td>
                        <td class="r">{{ fmt_num($b->sales) }}</td>
                        <td class="r">{{ fmt_num($b->incentive) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
        @include('partials.print-footer', ['signatures' => ['Approved by', 'Received by']])
    </main>
</body>
</html>
