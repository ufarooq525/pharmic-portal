<x-layouts.app title="My territory" description="Your incentive, payslip, and your customers' sales.">
    <x-page-header :title="$rep->name.' · '.$rep->territory->name" sub="Your incentive on {{ $period->format('F Y') }} invoices, and the customer sales credited to you.">
        <a href="{{ route('payroll.payslip', [$rep, 'period' => $period->format('Y-m')]) }}" data-drawer="#payslip" data-drawer-title="My payslip · {{ $period->format('F Y') }}" class="btn btn-primary">My payslip</a>
    </x-page-header>

    <div class="grid grid-cols-[repeat(auto-fit,minmax(180px,1fr))] gap-3.5">
        <x-kpi label="Invoiced (Ex-FP)" :value="fmt_rs($pay['sales'] ?? 0)" note="lines credited to you" />
        <x-kpi label="Incentive" :value="fmt_rs($pay['incentive'] ?? 0)" note="on those invoices" />
        <x-kpi label="Customer sales (Ex-FP)" :value="fmt_rs($customers->sum('sales'))" :note="$customers->where('units', '>', 0)->count().' customers bought · direct and distributor sales'" />
        <x-kpi label="Net pay" :value="(float) ($pay['base'] ?? 0) ? fmt_rs($pay['net'] ?? 0, 2) : 'Not set up'" :note="(float) ($pay['base'] ?? 0) ? 'after deductions' : 'gross salary not set yet'" />
    </div>

    <section class="card" aria-labelledby="my-h">
        <h2 id="my-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c1)"><x-icon name="store" /></span>My customers</h2>
        @if ($customers->isNotEmpty())
            <div class="table-wrap">
                <table class="data territory-table">
                    <thead><tr><th scope="col">Customer</th><th scope="col">Distributor</th><th scope="col" class="r">Units</th><th scope="col" class="r">Bonus</th><th scope="col" class="r">Sales Rs</th></tr></thead>
                    <tbody>
                    @foreach ($customersPage = \App\Support\Paginate::collection($customers, 25) as $c)
                        <tr>
                            <td><span class="block font-semibold" data-source-name="{{ $c->name }}">{{ imported_name($c->name) }}</span><span class="text-[13px] text-muted">{{ $c->area ?: 'No area' }}</span></td>
                            <td>{{ $c->distributor }}</td>
                            <td class="r">{{ fmt_num($c->units) }}</td>
                            <td class="r">{{ fmt_num($c->bonus) }}</td>
                            <td class="r">{{ fmt_num($c->sales) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $customersPage->links() }}
        @else
            <x-empty>No customers are linked to you yet. Ask Accounts to link your customers.</x-empty>
        @endif
    </section>
</x-layouts.app>
