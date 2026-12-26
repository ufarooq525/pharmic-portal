@php
    $q = ['period' => $period->format('Y-m')];
    $current = $period->format('Y-m');
    $count = fn ($n) => fmt_num($n, floor($n) == $n ? 0 : 2);
    $owing = $rows->where('due', '>', 0);
@endphp
<x-layouts.app title="Salesman incentive" description="Each salesman's per-pack incentive for the month, what was paid and what is due.">
    <x-page-header title="Salesman incentive" :sub="$period->format('F Y').' · '.($closed ? 'Closed month.' : 'Use the ⋯ menu to record a payment or open the slip.')" />
    <nav class="tabs" aria-label="Pay calculation">
        <a class="tab" href="{{ route('payroll.index', $q) }}">Payroll</a>
        <a class="tab" href="{{ route('payroll.packs', $q) }}">Per-pack preview</a>
        <a class="tab" aria-current="page" href="{{ route('payroll.salesmen', $q) }}">Salesmen</a>
        <a class="tab" href="{{ route('payroll.distributor', $q) }}">Distributor sales</a>
    </nav>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-kpi label="Incentive earned" :value="fmt_rs($rows->sum('amount'), 2)" :note="($n = $rows->where('amount', '>', 0)->count()).' '.str('salesman')->plural($n)" />
        <x-kpi label="Paid" :value="fmt_rs($rows->sum('paid'), 2)" note="For this month" />
        <x-kpi label="Still due" :value="fmt_rs($owing->sum('due'), 2)" :note="$owing->count().' not paid in full'" />
        <x-kpi label="Packs with no salesman" :value="$count($unassigned)" note="Earn no salesman incentive" />
    </div>

    <section class="card gap-3" aria-labelledby="salesmen-h">
        <h2 id="salesmen-h" class="card-title card-title-icon"><span class="card-icon"><x-icon name="wallet" /></span>{{ $period->format('F Y') }} salesman incentive</h2>
        @if ($rows->isEmpty())
            <p class="rounded-xl border border-line p-5 text-center">No packs credited to a salesman for {{ $period->format('F Y') }}. Assign salesmen to customers and products in Customers → Salesmen.</p>
        @else
            <div class="table-wrap">
                <table class="data" data-cards="1 4 6 7">
                    <thead>
                    <tr>
                        <th scope="col">Salesman</th><th scope="col" class="r">Direct packs</th><th scope="col" class="r">File packs</th>
                        <th scope="col" class="r">Incentive</th><th scope="col" class="r">Paid</th><th scope="col" class="r">Due</th>
                        <th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td class="font-bold">{{ $row['name'] }}@if ($row['no_rate'])<small class="block font-normal text-warn">{{ $count($row['no_rate']) }} packs without a salesman rate</small>@endif</td>
                            <td class="r">{{ $count($row['direct']) }}</td>
                            <td class="r">{{ $count($row['reported']) }}</td>
                            <td class="r">{{ fmt_num($row['amount'], 2) }}</td>
                            <td class="r">{{ fmt_num($row['paid'], 2) }}</td>
                            <td class="r font-extrabold">{{ fmt_num($row['due'], 2) }}</td>
                            <td><x-chip :tone="in_array($row['status'], ['Paid', 'Nothing due'], true) ? 'ok' : ($row['status'] === 'Unpaid' ? 'mute' : 'warn')">{{ $row['status'] }}</x-chip></td>
                            <td class="whitespace-nowrap text-right">
                                <a href="{{ route('payroll.salesmen.slip', [$row['id']] + $q) }}" data-force-drawer data-drawer="#salesman-slip" data-drawer-title="Incentive slip · {{ $row['name'] }}" class="btn btn-sm" aria-label="Incentive slip for {{ $row['name'] }}" data-row-target>Slip</a>
                                @if ($canEdit && $row['due'] > 0)
                                    <x-row-menu id="salesman-actions-{{ $row['id'] }}" label="More actions for {{ $row['name'] }}">
                                        <a href="{{ route('payroll.salesmen', $q + ['pay' => $row['id']]) }}#record-salesman-pay" data-force-drawer data-drawer="#record-salesman-pay" class="menu-item">Record payment</a>
                                    </x-row-menu>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr>
                        <th scope="row">Total</th><td class="r">{{ $count($rows->sum('direct')) }}</td><td class="r">{{ $count($rows->sum('reported')) }}</td>
                        <td class="r font-bold">{{ fmt_num($rows->sum('amount'), 2) }}</td><td class="r font-bold">{{ fmt_num($rows->sum('paid'), 2) }}</td>
                        <td class="r font-bold">{{ fmt_num($owing->sum('due'), 2) }}</td><td></td><td></td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        @endif
        @if ($noRate)
            <p class="m-0 text-sm text-warn">{{ $count($noRate) }} packs earn nothing because their product has no salesman rate. Add one in Inventory → Products &amp; prices.</p>
        @endif
        <p class="m-0 text-[13px] text-muted">Each salesman earns the product's salesman rate per pack on the same packs as the medical reps' per-pack incentive (direct invoices and confirmed customer files, no bonus packs), for the customers and products assigned to them. A file confirmed later adds to the month, and the extra shows as due.</p>
    </section>

    @if ($canEdit && ($row = $rows->get($paying)) && $row['due'] > 0)
        <section id="record-salesman-pay" class="card" data-drawer-source>
            <h2 class="card-title">Record payment</h2>
            <form method="post" action="{{ route('payroll.salesmen.record', $row['id']) }}" class="grid gap-4">
                @csrf
                <input type="hidden" name="token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="period" value="{{ $current }}">
                <input type="hidden" name="expected_due" value="{{ $row['due'] }}">
                <div class="rounded-xl border border-line p-4">
                    <b>{{ $row['name'] }} · {{ $period->format('F Y') }}</b>
                    <div class="text-muted">Incentive {{ fmt_rs($row['amount'], 2) }} · Paid {{ fmt_rs($row['paid'], 2) }}</div>
                    <div class="mt-2 text-lg font-bold">Due {{ fmt_rs($row['due'], 2) }}</div>
                </div>
                <label class="label">Amount paid, Rs
                    <input required name="amount" type="number" min="0.01" step="0.01" max="{{ $row['due'] }}" value="{{ old('amount', $row['due']) }}" class="field num mt-1">
                </label>
                <div>
                    <label for="salesman-paid-on" class="label">Payment date</label>
                    <input required id="salesman-paid-on" name="paid_on" type="date" value="{{ old('paid_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="field mt-1">
                </div>
                <label class="label">Method
                    <select name="method" class="field mt-1">
                        @foreach (['cash', 'bank', 'cheque', 'mobile'] as $method)
                            <option value="{{ $method }}" @selected(old('method') === $method)>{{ ucfirst($method) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="label">Reference (optional)
                    <input name="reference" maxlength="120" value="{{ old('reference') }}" class="field mt-1">
                </label>
                <div class="flex flex-wrap gap-2">
                    <button class="btn btn-primary">Record payment</button>
                    <button type="button" class="btn" data-drawer-close>Cancel</button>
                </div>
            </form>
        </section>
    @endif
</x-layouts.app>
