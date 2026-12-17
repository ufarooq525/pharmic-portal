<x-layouts.app title="My territory" description="Your sales, customers and monthly payslip.">
    <x-page-header :title="$profile->name.' · '.$profile->territory?->name" sub="My territory">
        <a href="{{ route('payroll.payslip', [$profile, 'period' => $period->format('Y-m')]) }}" data-drawer="#payslip" data-drawer-title="My payslip · {{ $period->format('F Y') }}" class="btn btn-primary">My payslip</a>
    </x-page-header>
    <section class="card flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
        <b>{{ $period->format('F Y') }} payroll</b>
        <span>Invoiced (Ex-FP) <b>{{ fmt_rs($pay['sales'] ?? 0,2) }}</b></span>
        <span>Incentive <b>{{ fmt_rs($pay['incentive'] ?? 0,2) }}</b></span>
        <span>Net pay <b>{{ (float) ($pay['base'] ?? 0) ? fmt_rs($pay['net'] ?? 0,2) : 'Not set up' }}</b></span>
    </section>
    @include('sales::_performance')
</x-layouts.app>
