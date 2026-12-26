@php
    $month = $period->format('F Y');
    $date = fn ($date) => \Carbon\CarbonImmutable::parse($date)->format('d-m-Y');
    $count = fn ($n) => fmt_num($n, floor($n) == $n ? 0 : 2);
@endphp
<!doctype html>
<html lang="en" data-theme="light">
<head>
    @include('partials.icons')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Incentive slip {{ $row['name'] }} · {{ $month }}</title>
    <meta name="robots" content="noindex, nofollow, noarchive">
    @if($pdf ?? false)
        @include('pdf.style')
    @else
    <script src="{{ asset('document-share.js') }}" defer></script>
    @include('partials.view-transition-guard')
    @vite(['resources/css/app.css'])
    <script>
        try {
            const root = document.documentElement;
            const theme = localStorage.getItem('pharmic-theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            root.dataset.theme = theme;
            addEventListener('beforeprint', () => root.dataset.theme = 'light');
            addEventListener('afterprint', () => root.dataset.theme = theme);
        } catch {}
    </script>
    <style>
        @media print {
            @page { margin: 10mm; }
            .no-print { display: none !important; }
            body { background: #fff; padding: 0 !important; }
            #salesman-slip { font-size: 10pt; line-height: 1.3; gap: 10px; box-shadow: none; padding: 0; border: none; }
            #salesman-slip section, #salesman-slip article { break-inside: avoid; }
        }
    </style>
    @endif
</head>
<body class="mx-auto flex max-w-[850px] flex-col gap-4 p-3 sm:p-6">
    <div class="no-print"><button type="button" class="btn btn-primary" onclick="window.print()">Print / save as PDF</button> <x-pdf-actions :url="request()->fullUrl()" /></div>
    <main id="salesman-slip" class="card min-w-0 gap-4 [overflow-wrap:anywhere]">
        <h2 class="sr-only">Incentive slip · {{ $row['name'] }} · {{ $month }}</h2>
        <div class="drawer-only no-print">
            <x-pdf-actions :url="request()->fullUrl()" />
            <a href="{{ request()->fullUrl() }}" target="_blank" rel="noopener" class="btn btn-primary btn-sm">Print / save as PDF</a>
        </div>
        <div class="payroll-heading">
            <x-letterhead :image="$logo ?? null">
                <span class="label">Salesman incentive · {{ $month }}</span>
                <b class="text-lg">{{ $row['name'] }}</b>
                <span>Salesman</span>
            </x-letterhead>
        </div>

        <section class="grid grid-cols-2 gap-2 rounded-xl bg-ok-soft p-3 sm:grid-cols-3">
            <div><span>Incentive</span><b class="block text-lg">{{ fmt_rs($row['amount'], 2) }}</b></div>
            <div><span>Paid</span><b class="block text-lg">{{ fmt_rs($row['paid'], 2) }}</b></div>
            <div><span>{{ $row['status'] }} · Due</span><b class="block text-lg">{{ fmt_rs($row['due'], 2) }}</b></div>
        </section>

        <section>
            <b>Packs credited · {{ $month }}</b>
            <div class="flex justify-between gap-2 border-b border-line py-1"><span>Direct invoices</span><span class="num">{{ $count($row['direct']) }}</span></div>
            <div class="flex justify-between gap-2 border-b border-line py-1"><span>Distributor customer files</span><span class="num">{{ $count($row['reported']) }}</span></div>
            @if ($row['no_rate'])
                <div class="flex justify-between gap-2 border-b border-line py-1"><span>Of which no salesman rate (earn nothing)</span><span class="num">{{ $count($row['no_rate']) }}</span></div>
            @endif
            <div class="flex justify-between gap-2 pt-1 font-bold"><span>Incentive (Rs)</span><span class="num">{{ fmt_num($row['amount'], 2) }}</span></div>
        </section>
        @if ($row['amount'] > 0)
            <small>Incentive in words · {{ amount_in_words($row['amount']) }}</small>
        @endif

        @if ($payments->isNotEmpty())
            <div>
                <b>Payments against {{ $month }}</b>
                @foreach ($payments as $payment)
                    <article class="flex flex-wrap justify-between gap-1 border-t border-line py-1">
                        <span>{{ $date($payment->paid_on) }} · {{ ucfirst($payment->method) }}
                            @if ($payment->reference) · {{ $payment->reference }} @endif
                            <small class="text-muted"> · Recorded by {{ $payment->recorder }}</small>
                        </span>
                        <b>{{ fmt_rs($payment->amount, 2) }}</b>
                    </article>
                @endforeach
            </div>
        @else
            <p class="m-0 text-muted">No payments recorded for {{ $month }} yet.</p>
        @endif
        @include('partials.print-footer', ['signatures' => ['Approved by', 'Received by']])
    </main>
</body>
</html>
