@php
    $r = collect($rows);
    $page = \App\Support\Paginate::collection($r, 25);
    $q = ['period' => $period->format('Y-m')];
    $current = $period->format('Y-m');
    $hasPay = $months->contains(fn ($m) => $m->format('Y-m') === $current);
    $prev = $period->subMonthNoOverflow()->format('Y-m');
    $next = $period->addMonthNoOverflow()->format('Y-m');
    $latest = $months->first();
    $isEmpty = $r->sum('sales') == 0 && $r->sum('allowance') == 0 && $r->sum('deductions') == 0;
    // A rep without a base salary has no real "net pay" yet: say so instead of showing a figure to pay.
    $noSalary = $r->filter(fn ($row) => ! (float) $row['base']);
    $setUpUrl = auth()->user()->can('reps.edit') ? route('reps.index') : null;
@endphp
<x-layouts.app title="Rep payroll" description="Review monthly pay, contributions and payments.">
    <x-page-header title="Rep payroll" sub="Use the ⋯ menu to adjust pay or record a payment. The first salary payment locks the slip." />

    @if (auth()->user()->can('imports.view') && auth()->user()->can('invoices.view'))
        <nav class="tabs" aria-label="Pay calculation">
            <a class="tab" aria-current="page" href="{{ route('payroll.index', $q) }}">Payroll</a>
            <a class="tab" href="{{ route('payroll.packs', $q) }}">Per-pack preview</a>
            <a class="tab" href="{{ route('payroll.salesmen', $q) }}">Salesmen</a>
            <a class="tab" href="{{ route('payroll.distributor',$q) }}">Distributor sales</a>
        </nav>
    @endif

    <nav class="flex flex-wrap items-center gap-2" aria-label="Payroll month">
        <a href="{{ route('payroll.index', ['period' => $prev]) }}" class="btn btn-icon" aria-label="Previous month, {{ $period->subMonthNoOverflow()->format('F Y') }}" title="Previous month">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        </a>
        <b class="min-w-[140px] text-center">{{ $period->format('F Y') }}</b>
        <a href="{{ route('payroll.index', ['period' => $next]) }}" class="btn btn-icon" aria-label="Next month, {{ $period->addMonthNoOverflow()->format('F Y') }}" title="Next month">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
        </a>
        @if ($months->count() && ! $hasPay)
            <span class="text-[13px] text-muted">No invoices this month. Latest payroll: <a href="{{ route('payroll.index', ['period' => $latest->format('Y-m')]) }}">{{ $latest->format('F Y') }}</a>.</span>
        @endif
    </nav>

    @if ($noRepSales > 0)
        {{-- Some of the month's invoices name no medical rep, so their incentive goes to nobody --}}
        <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-dashed border-line bg-surface px-4 py-3.5" role="note">
            <span class="flex size-9 flex-none items-center justify-center rounded-full bg-warn-soft text-warn"><x-icon name="alert" /></span>
            <p class="m-0 min-w-0 flex-1">
                <b>{{ fmt_rs($noRepSales) }} of {{ $period->format('F') }} invoices earns no incentive</b>: {{ $noRepInvoices }} {{ str('invoice')->plural($noRepInvoices) }} {{ $noRepInvoices === 1 ? 'has' : 'have' }} products with no medical rep.
                <span class="text-muted">If that was a mistake, cancel the invoice and issue it again with the right rep.</span>
            </p>
            <a href="{{ route('invoices.index', $q) }}" class="btn btn-primary btn-sm">Invoices</a>
        </div>
    @elseif ($monthSales == 0 && $isEmpty)
        <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-dashed border-line bg-surface px-4 py-3.5" role="note">
            <span class="flex size-9 flex-none items-center justify-center rounded-full bg-warn-soft text-warn"><x-icon name="alert" /></span>
            <p class="m-0 min-w-0 flex-1">
                <b>No invoices in {{ $period->format('F Y') }} yet</b>, so there is no incentive to pay for this month.
                <span class="text-muted">Incentive comes from the invoices you issue, based on the rep credited on each line.</span>
            </p>
            @if (auth()->user()->can('invoices.view') && auth()->user()->can('invoices.issue'))
                <a href="{{ route('invoices.index', $q + ['new' => 1]) }}" class="btn btn-sm">Create invoice</a>
            @endif
            @if ($latest && $latest->format('Y-m') !== $current)
                <a href="{{ route('payroll.index', ['period' => $latest->format('Y-m')]) }}" class="btn btn-primary btn-sm">Open {{ $latest->format('F Y') }} payroll</a>
            @endif
        </div>
    @endif

    @if ($noSalary->isNotEmpty())
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-warn-soft p-3">
            <span>{{ $noSalary->count() }} of {{ $r->count() }} reps need a gross salary. Totals exclude these reps.</span>
            @if ($setUpUrl)<a href="{{ $setUpUrl }}" class="btn btn-sm">Set up salaries</a>@endif
        </div>
    @endif

    @php
        $ready = $r->filter(fn ($row) => $row['base']);
    @endphp
    <div class="payroll-summary grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-kpi label="Total package" :value="fmt_rs($ready->sum('package'), 2)" :note="$ready->count().' reps'" />
        <x-kpi label="Net payroll" :value="fmt_rs($ready->sum('net'), 2)" note="After deductions" />
        <x-kpi label="Salary paid" :value="fmt_rs($ready->sum('paid'), 2)" note="For these slips" />
        <x-kpi label="Still due" :value="fmt_rs($ready->sum('due'), 2)" :note="$ready->where('due','>',0)->count().' unpaid in full'" />
    </div>

    <section class="card" aria-labelledby="pay-h">
        <h2 id="pay-h" class="card-title card-title-icon"><span class="card-icon"><x-icon name="wallet" /></span>{{ $period->format('F Y') }} payroll</h2>
        <div class="table-wrap">
            <table class="data" data-cards="1 5 7 8 9">
                <thead>
                <tr>
                    <th scope="col">Medical rep</th>
                    @foreach (['Gross','Incentive','Package','Net pay','Paid','Due'] as $label)
                        <th scope="col" class="r">{{ $label }}</th>
                    @endforeach
                    <th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($page as $row)
                    @php
                        $rep = $row['rep'];
                        $person = $row['profile'];
                        $missing = !$row['base'];
                        $payUrl = route('payroll.index', $q + ['pay' => $rep->id]);
                    @endphp
                    <tr>
                        <td class="font-bold">{{ $person['name'] }}<small class="block font-normal text-muted">{{ $person['territory'] }}</small></td>
                        @foreach (['base','incentive','package','net','paid','due'] as $key)
                            <td @class(['r', 'font-extrabold' => $key === 'due'])>{{ $missing && $key !== 'incentive' ? '—' : fmt_num($row[$key],2) }}</td>
                        @endforeach
                        <td><x-chip :tone="$row['status'] === 'Paid' ? 'ok' : ($row['paid'] || $missing || $row['net'] < 0 ? 'warn' : 'mute')">{{ $row['status'] }}</x-chip></td>
                        <td class="whitespace-nowrap text-right">
                            <a href="{{ route('payroll.payslip', [$rep] + $q) }}" data-force-drawer data-drawer="#payslip" data-drawer-title="Payslip · {{ $person['name'] }}" class="btn btn-sm" aria-label="Payslip for {{ $person['name'] }}" data-row-target>Payslip</a>
                            @if (! $missing || $canEdit)
                                <x-row-menu id="pay-actions-{{ $rep->id }}" label="More actions for {{ $person['name'] }}">
                                    @if ($canEdit)
                                        @unless ($row['locked'])
                                            <a href="{{ route('payroll.index', $q + ['edit' => $rep->id]) }}#adjust" data-force-drawer data-drawer="#adjust" class="menu-item">Adjust pay</a>
                                        @endunless
                                        @if (!$missing && $row['due'] > 0)
                                            <a href="{{ $payUrl }}#record-pay" data-force-drawer data-drawer="#record-pay" class="menu-item">Record salary payment</a>
                                        @endif
                                        @if ($rep->is_active)
                                            <a href="{{ $payUrl }}&amp;advance=1#record-pay" data-force-drawer data-drawer="#record-pay" class="menu-item">Record advance</a>
                                        @endif
                                    @endif
                                    @unless ($missing)
                                        <a href="{{ whatsapp_url($rep->phone, \App\Support\Company::get()->name.' payslip, '.$period->format('F Y')."\n".$person['name'].' · '.$person['territory']."\nTotal package ".fmt_rs($row['package'],2)."\nNet pay ".fmt_rs($row['net'],2)."\nPaid ".fmt_rs($row['paid'],2)." · Due ".fmt_rs($row['due'],2)) }}" target="_blank" rel="noopener" class="menu-item">Share on WhatsApp</a>
                                    @endunless
                                </x-row-menu>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9">No reps on payroll for this month.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $page->links() }}
        @if (\App\Modules\Payroll\Support\IncentiveBasis::perPack($period))
            <p class="m-0 text-[13px] text-muted">Incentive this month = the invoice incentive % at Ex-FP <b>plus</b> the per-pack incentive on each rep’s packs on direct invoices and distributor customer files, less returns and credit notes, plus any product target bonus reached. See the per-pack tab for the pack lines.</p>
        @else
            <p class="m-0 text-[13px] text-muted">Incentives use this month’s invoice percentages at Ex-FP, less returns and credit notes, plus any product target bonus reached (packs on direct invoices and distributor customer files). Per-pack estimates stay in the preview.</p>
        @endif
    </section>
    @if ($canEdit)
        @include('payroll::entries')
    @endif
</x-layouts.app>
