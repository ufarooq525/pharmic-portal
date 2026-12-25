<!doctype html>
<html lang="en" data-theme="light">
<head>
    @include('partials.icons')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cash challan {{ $challan->number }}</title>
    <meta name="robots" content="noindex, nofollow, noarchive">
    @include('partials.view-transition-guard')
    @vite(['resources/css/app.css'])
</head>
<body class="bg-surface p-6 text-ink">
    <main class="mx-auto grid max-w-3xl gap-4">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="m-0 text-xl font-bold">{{ \App\Support\Company::get()->name }} · Cash challan</h1>
                <p class="m-0 text-muted">{{ $challan->number }} · {{ $challan->challan_date->format('d-m-Y') }} · Salesman {{ $challan->salesman->name }}</p>
            </div>
            <button type="button" class="btn no-print" onclick="window.print()">Print</button>
        </header>
        <table class="data">
            <thead><tr><th scope="col">Date</th><th scope="col">Received from</th><th scope="col">Reference</th><th scope="col" class="r">Cash (Rs)</th></tr></thead>
            <tbody>
            @foreach ($challan->payments->sortBy('paid_on') as $payment)
                <tr>
                    <td>{{ $payment->paid_on->format('d-m-Y') }}</td>
                    <td>{{ $payment->customer?->name ?? $payment->distributor?->name }}</td>
                    <td>{{ $payment->reference }}</td>
                    <td class="r">{{ fmt_num($payment->amount, 2) }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><th scope="row" colspan="3">Total cash handed in</th><td class="r font-bold">{{ fmt_num($challan->amount, 2) }}</td></tr></tfoot>
        </table>
        <div class="grid grid-cols-2 gap-6 pt-10">
            <p class="m-0 border-t border-line pt-2">Handed in by {{ $challan->salesman->name }}</p>
            <p class="m-0 border-t border-line pt-2">
                @if ($challan->isReceived())
                    Received by {{ $challan->receivedBy?->name }} on {{ $challan->received_at->format('d-m-Y') }}
                @else
                    Received by (office)
                @endif
            </p>
        </div>
    </main>
</body>
</html>
