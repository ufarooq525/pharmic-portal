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
    $allMissing = $r->isNotEmpty() && $noSalary->count() === $r->count();
    $setUpUrl = auth()->user()->can('reps.edit') ? route('reps.index') : null;
@endphp
<x-layouts.app title="Rep payroll" description="Base salary plus the percentage incentive each medical rep earned on the company's invoices.">
    <x-page-header title="Rep payroll" sub="Base salary plus the percentage incentive each medical rep earned on {{ $period->format('F') }} invoices. Each product line counts for one rep. Returns and cancellations reduce the incentive." />

    @if (auth()->user()->can('imports.view') && auth()->user()->can('invoices.view'))
        <nav class="tabs" aria-label="Pay calculation">
            <a class="tab" aria-current="page" href="{{ route('payroll.index', $q) }}">Payroll</a>
            <a class="tab" href="{{ route('payroll.packs', $q) }}">Per-pack preview</a>
        </nav>
    @endif

    {{-- The month is the working month (sidebar); previous and next step through it --}}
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
        {{-- Set up salary state: no "to pay" total until every rep has a base salary --}}
        <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-dashed border-warn bg-surface px-4 py-3.5" role="note">
            <span class="flex size-9 flex-none items-center justify-center rounded-full bg-warn-soft text-warn"><x-icon name="alert" /></span>
            <p class="m-0 min-w-0 flex-1">
                <b>Set up salaries first: {{ $allMissing ? 'no medical rep has a base salary yet' : $noSalary->count().' of '.$r->count().' medical reps have no base salary' }}.</b>
                <span class="text-muted">Until then this page shows incentive only, not what to pay. {{ $setUpUrl ? '' : 'Ask someone who manages medical reps to set them.' }}</span>
            </p>
            @if ($setUpUrl)<a href="{{ $setUpUrl }}" class="btn btn-primary btn-sm">Set up salaries</a>@endif
        </div>
    @endif

    <div class="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3.5">
        <x-kpi label="Base salaries" :value="$allMissing ? 'Not set up' : fmt_rs($r->sum('base'))" :note="$noSalary->isNotEmpty() && ! $allMissing ? $noSalary->count().' of '.$r->count().' reps not set' : $r->count().' medical reps'" />
        <x-kpi label="Incentive" :value="fmt_rs($r->sum('incentive'))" :note="'on '.$period->format('F').' invoices'" />
        @if ($noSalary->isEmpty())
            <x-kpi label="Net payroll" :value="fmt_rs($r->sum('net'))" note="to pay" />
        @else
            <x-kpi label="Net payroll" value="Incomplete" note="set up every base salary first" />
        @endif
    </div>

    <section class="card" aria-labelledby="pay-h">
        <h2 id="pay-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c4)"><x-icon name="wallet" /></span>{{ $period->format('F Y') }} payroll</h2>
        <div class="table-wrap">
            <table class="data" data-cards="1 8 9">
                <thead>
                <tr>
                    <th scope="col">Medical rep</th><th scope="col">Territory</th><th scope="col" class="r">Sales Ex-FP</th><th scope="col" class="r">Base salary</th><th scope="col" class="r">Incentive</th>
                    <th scope="col" class="r">Allowance</th><th scope="col" class="r">Deductions</th><th scope="col" class="r">Net pay</th><th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($page as $row)
                    @php($rep = $row['rep'])
                    <tr>
                        <td class="font-bold">{{ $rep->name }}@if ($row['note'])<span class="block text-[13px] font-normal text-muted">{{ $row['note'] }}</span>@endif</td>
                        <td>{{ $rep->territory->name }}</td>
                        <td class="r">{{ fmt_num($row['sales']) }}</td>
                        @php($missing = ! (float) $row['base'])
                        <td class="r">@if ($missing)<x-chip tone="warn">Not set</x-chip>@else{{ fmt_num($row['base']) }}@endif</td>
                        <td class="r">{{ fmt_num($row['incentive']) }}</td>
                        <td class="r">{{ fmt_num($row['allowance']) }}</td>
                        <td class="r">{{ fmt_num($row['deductions']) }}</td>
                        <td class="r font-extrabold">@if ($missing)<span class="text-[13px] font-semibold text-muted">Set salary</span>@else{{ fmt_num($row['net']) }}@endif</td>
                        <td class="whitespace-nowrap text-right">
                            <a href="{{ route('payroll.payslip', [$rep] + $q) }}" data-drawer="#payslip" data-drawer-title="Payslip · {{ $rep->name }}" class="btn btn-sm" aria-label="Payslip for {{ $rep->name }}" data-row-target>Payslip</a>
                            @if (! $missing || $canEdit)
                                <x-row-menu id="pay-actions-{{ $rep->id }}" label="More actions for {{ $rep->name }}">
                                    @unless ($missing)
                                        <a href="{{ whatsapp_url($rep->phone, \App\Support\Company::get()->name." payslip, {$period->format('F Y')}\n{$rep->name} · {$rep->territory->name}\nBase ".fmt_rs($row['base']).' + incentive '.fmt_rs($row['incentive']).($row['allowance'] ? ' + allowance '.fmt_rs($row['allowance']) : '').($row['deductions'] ? ' − deductions '.fmt_rs($row['deductions']) : '')."\nNet pay: ".fmt_rs($row['net'])) }}" target="_blank" rel="noopener" class="menu-item">Share on WhatsApp</a>
                                    @endunless
                                    @if ($canEdit)<a href="{{ route('payroll.index', $q + ['edit' => $rep->id]) }}#adjust" data-drawer="#adjust" class="menu-item">Adjust</a>@endif
                                </x-row-menu>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                <tr><td>Total</td><td></td><td class="r">{{ fmt_num($r->sum('sales')) }}</td><td class="r">{{ fmt_num($r->sum('base')) }}</td><td class="r">{{ fmt_num($r->sum('incentive')) }}</td><td class="r">{{ fmt_num($r->sum('allowance')) }}</td><td class="r">{{ fmt_num($r->sum('deductions')) }}</td><td class="r">{{ $noSalary->isEmpty() ? fmt_num($r->sum('net')) : '' }}</td><td></td></tr>
                </tfoot>
            </table>
        </div>
        {{ $page->links() }}
        <p class="m-0 text-[13px] text-muted">Incentive is each product’s incentive % on the Ex-FP value of the invoices that name the rep, less their return invoices and credit notes. Distributors’ monthly files are statistics only and don’t change pay. Base salaries and phone numbers are set under Setup → Medical reps.</p>
    </section>

    @if ($canEdit && ($row = $r->first(fn ($x) => $x['rep']->id === $editing)))
        <section id="adjust" class="card scroll-mt-4" aria-labelledby="adj-h" data-drawer-source>
            <h2 id="adj-h" class="card-title">Adjust {{ $row['rep']->name }}’s {{ $period->format('F') }} pay</h2>
            <form method="post" action="{{ route('payroll.adjust', $row['rep']) }}" class="grid gap-4 sm:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
                @csrf
                @method('put')
                <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                <div class="flex flex-col gap-1.5">
                    <label for="adj-a" class="label">Allowance, Rs</label>
                    <input id="adj-a" name="allowance" type="number" min="0" step="1" value="{{ old('allowance', $row['allowance']) }}" class="field num">
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="adj-d" class="label">Deductions, Rs</label>
                    <input id="adj-d" name="deductions" type="number" min="0" step="1" value="{{ old('deductions', $row['deductions']) }}" class="field num">
                </div>
                <div class="flex flex-col gap-1.5 sm:col-span-2">
                    <label for="adj-n" class="label">Note (shows on the payslip)</label>
                    <input id="adj-n" name="note" maxlength="255" value="{{ old('note', $row['note']) }}" class="field" placeholder="e.g. Advance recovered">
                </div>
                <div class="flex gap-2 sm:col-span-full">
                    <button class="btn btn-primary">Save</button>
                    <button type="button" class="btn" data-drawer-close>Cancel</button>
                </div>
            </form>
        </section>
    @endif
</x-layouts.app>
