@php
    $person = $row['profile'];
    $month = $period->format('F Y');
    $money = fn ($amount) => is_null($amount) ? 'Not entered' : fmt_num($amount, 2);
    $date = fn ($date) => \Carbon\CarbonImmutable::parse($date)->format('d-m-Y');
@endphp
<!doctype html>
<html lang="en" data-theme="light">
<head>
    @include('partials.icons')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payslip {{ $person['name'] }} · {{ $month }}</title>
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
            #payslip { font-size: 10pt; line-height: 1.3; gap: 10px; box-shadow: none; padding: 0; border: none; }
            #payslip section, #payslip header, #payslip footer, #payslip article { break-inside: avoid; }
        }
    </style>
    @endif
</head>
<body class="mx-auto flex max-w-[850px] flex-col gap-4 p-3 sm:p-6">
    <div class="no-print"><button type="button" class="btn btn-primary" onclick="window.print()">Print / save as PDF</button> <x-pdf-actions :url="request()->fullUrl()" /></div>
    <main id="payslip" class="card min-w-0 gap-4 [overflow-wrap:anywhere]">
        <h2 class="sr-only">Payslip · {{ $person['name'] }} · {{ $month }}</h2>
        <div class="drawer-only no-print">
            <x-pdf-actions :url="request()->fullUrl()" />
            <a href="{{ request()->fullUrl() }}" target="_blank" rel="noopener" class="btn btn-primary btn-sm">Print / save as PDF</a>
        </div>
        <div class="payroll-heading">
        <x-letterhead :image="$logo ?? null">
            <span class="label">Payslip · {{ $month }}</span>
            <b class="text-lg">{{ $person['name'] }}</b>
            <span>{{ $person['designation'] ?: 'Medical rep' }} · {{ $person['territory'] }}</span>
            @if ($person['employee_code'] || $person['joined_on'])
                <small>{{ $person['employee_code'] }} {{ $person['joined_on'] ? ' Joined '.$date($person['joined_on']) : '' }}</small>
            @endif
        </x-letterhead>
        </div>

        <section class="grid grid-cols-2 gap-2 rounded-xl bg-ok-soft p-3 sm:grid-cols-3">
            <div><span>Net pay</span><b class="block text-lg">{{ $row['base'] ? fmt_rs($row['net'],2) : 'Set salary' }}</b></div>
            <div><span>Salary paid</span><b class="block text-lg">{{ fmt_rs($row['paid'],2) }}</b></div>
            <div><span>{{ $row['status'] }} · Due</span><b class="block text-lg">{{ $row['base'] ? fmt_rs($row['due'],2) : '—' }}</b></div>
        </section>

        <section class="grid gap-4 sm:grid-cols-2 print:grid-cols-2">
            @foreach ([
                'Earnings' => ['base'=>'Gross salary','allowance'=>'Allowance','expenses'=>'Expenses','mobile'=>'Mobile','miscellaneous'=>'Miscellaneous','incentive'=>'Incentive · '.$period->format('M Y')],
                'Deductions' => ['deductions'=>'Other deductions','recovery'=>'Advance recovered','employee_pf'=>'Employee PF'],
            ] as $title => $items)
                <div>
                    <b>{{ $title }} (Rs)</b>
                    @foreach ($items as $field => $label)
                        <div class="flex justify-between gap-2 border-b border-line py-1">
                            <span>{{ $label }}</span><span class="num">{{ $money($row[$field]) }}</span>
                        </div>
                    @endforeach
                    <div class="flex justify-between gap-2 pt-1 font-bold">
                        @if ($title === 'Earnings')
                            <span>Total package</span><span class="num">{{ $money($row['package']) }}</span>
                        @else
                            <span>Total deductions</span><span class="num">{{ $money($row['package'] - $row['net']) }}</span>
                        @endif
                    </div>
                </div>
            @endforeach
        </section>
        @if ($row['base'] && $row['net'] >= 0)
            <small>Net pay in words · {{ amount_in_words($row['net']) }}</small>
        @endif
        @if ($row['note'])<p class="m-0">{{ $row['note'] }}</p>@endif
        <section class="rounded-xl border border-line p-3">
            <b>Provident fund through {{ $month }} (Rs)</b>
            <table class="w-full table-fixed text-right max-sm:text-xs">
                <thead><tr><th class="text-left">Share</th><th>Opening</th><th>Added</th><th>Closing</th></tr></thead>
                <tbody>
                @foreach (['employee'=>'Employee','company'=>'Company'] as $key => $label)
                    <tr>
                        <th class="text-left font-normal">{{ $label }}</th>
                        <td>{{ fmt_num($fund->{$key.'_open'},2) }}</td>
                        <td>{{ $money($row[$key.'_pf']) }}</td>
                        <td>{{ fmt_num($fund->$key,2) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="mt-1 flex flex-wrap justify-between gap-1 border-t border-line pt-1">
                <span>{{ $fund->first_pf ? 'Entries from '.\Carbon\CarbonImmutable::parse($fund->first_pf)->format('M Y') : 'No PF entries' }}</span>
                <b>Total PF {{ fmt_rs($fund->employee + $fund->company,2) }}</b>
            </div>
        </section>
        <section>
            <b>Cash paid through {{ $date($period->endOfMonth()) }}</b>
            <div class="mt-1 grid grid-cols-2 gap-2 sm:grid-cols-4 print:grid-cols-4">
                <div>Paid to date<b class="block">{{ fmt_rs($cash->total,2) }}</b></div>
                <div>Year to date<b class="block">{{ fmt_rs($cash->ytd,2) }}</b></div>
                <div>Advances included<b class="block">{{ fmt_rs($cash->advances,2) }}</b></div>
                <div>Unrecovered<b class="block">{{ fmt_rs($cash->advances - $fund->recovered,2) }}</b></div>
            </div>
            <small class="text-muted">{{ $cash->first_payment ? 'Recorded payments from '.$date($cash->first_payment).', by payment date.' : 'No payments recorded by this cutoff.' }} Earlier balances excluded.</small>
        </section>
        @if ($payments->isNotEmpty())
            <div>
                <b>Payments against {{ $month }}</b>
                @foreach ($payments as $payment)
                    <article class="flex flex-wrap justify-between gap-1 border-t border-line py-1">
                        <span>{{ $date($payment->paid_on) }} · {{ ucfirst($payment->kind) }} · {{ ucfirst($payment->method) }}
                            @if ($payment->reference) · {{ $payment->reference }} @endif
                            @if ($staff)<small class="text-muted"> · Recorded by {{ $payment->recorder }}</small>@endif
                        </span>
                        <b>{{ fmt_rs($payment->amount,2) }}</b>
                    </article>
                @endforeach
            </div>
        @endif
        @if ($breakdown)
            {{-- Incentive % by invoice account, then (from the per-pack start month) the per-pack incentive, then product targets reached. Older slips have no basis: all %. --}}
            @php($parts = collect($breakdown)->groupBy(fn ($b) => $b->basis ?? 'percent'))
            @foreach (['percent' => 'Incentive % by invoice account', 'pack' => 'Per-pack incentive', 'target' => 'Product targets reached'] as $basis => $heading)
                @continue(! $parts->has($basis))
                <div>
                    <b>{{ $heading }} · {{ $month }}</b>
                    @foreach ($parts[$basis] as $b)
                        @php($products = collect($b->products ?? []))
                        @if ($products->isEmpty())
                            {{-- Targets, and slips saved before product details were kept. --}}
                            <article class="flex flex-wrap justify-between gap-1 border-t border-line py-1">
                                @if ($basis === 'target')
                                    <span>{{ $b->name }} · {{ fmt_num($b->units) }} packs sold · {{ $b->area }}</span>
                                @else
                                    <span>{{ $b->name }} · {{ $b->area }} · {{ fmt_num($b->units) }} {{ $basis === 'pack' ? 'packs' : 'units' }} · {{ fmt_rs($b->sales,2) }} Ex-FP</span>
                                @endif
                                <b>{{ fmt_rs($b->incentive,2) }}</b>
                            </article>
                        @else
                            {{-- Opens to show how the amount is worked out, product by product. --}}
                            <details class="border-t border-line py-1">
                                <summary class="flex cursor-pointer flex-wrap justify-between gap-1">
                                    <span>{{ $b->name }} · {{ $b->area }} · {{ fmt_num($b->units) }} {{ $basis === 'pack' ? 'packs' : 'units' }} · {{ fmt_rs($b->sales,2) }} Ex-FP <span class="text-accent no-print">· How it adds up</span></span>
                                    <b>{{ fmt_rs($b->incentive,2) }}</b>
                                </summary>
                                @foreach ($products as $p)
                                    <p class="m-0 flex flex-wrap justify-between gap-1 py-0.5 pl-4 text-[12px] text-muted">
                                        @if ($basis === 'pack')
                                            <span>{{ data_get($p, 'name') }} · {{ fmt_num(data_get($p, 'units')) }} packs × {{ fmt_rs(data_get($p, 'rate'), 2) }}</span>
                                        @else
                                            <span>{{ data_get($p, 'name') }} · {{ fmt_num(data_get($p, 'units')) }} units · {{ fmt_rs(data_get($p, 'sales'), 2) }} Ex-FP × {{ fmt_num(data_get($p, 'rate'), 2) }}%</span>
                                        @endif
                                        <span class="num">{{ fmt_rs(data_get($p, 'amount'), 2) }}</span>
                                    </p>
                                @endforeach
                            </details>
                        @endif
                    @endforeach
                    @if ($parts->count() > 1)
                        <article class="flex justify-between gap-1 border-t border-line py-1 font-bold"><span>{{ ['pack' => 'Per-pack', 'target' => 'Target bonus'][$basis] ?? 'Incentive %' }} total</span><span>{{ fmt_rs($parts[$basis]->sum('incentive'),2) }}</span></article>
                    @endif
                </div>
            @endforeach
        @endif
        @include('partials.print-footer', ['signatures' => ['Approved by', 'Received by']])
    </main>
</body>
</html>
