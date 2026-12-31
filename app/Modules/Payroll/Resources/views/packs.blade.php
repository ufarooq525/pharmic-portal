@php
    $q = ['period' => $period->format('Y-m')];
    $selected = $repId ? $reps->get($repId) : null;
    $filter = $repId ? ['rep' => $repId] : [];
    $count = fn ($n) => fmt_num($n, floor($n) == $n ? 0 : 2);
    $packsFrom = \App\Modules\Payroll\Support\IncentiveBasis::packsFrom();
    $paying = \App\Modules\Payroll\Support\IncentiveBasis::perPack($period);
@endphp
<x-layouts.app title="Per-pack preview" description="Compare current incentives with direct and distributor customer sales.">
    <x-page-header title="Per-pack preview" :sub="$period->format('F Y').' · '.($closed ? 'Closed month. ' : '').($paying ? 'Payroll adds these per-pack amounts to the incentive %.' : 'Preview only. Payslips stay unchanged.')">
        <a class="btn" href="{{ route('payroll.packs.export', $q) }}" download>All sales CSV</a>
        <x-pdf-actions :url="route('payroll.packs.export', $q)" />
    </x-page-header>
    <nav class="tabs" aria-label="Pay calculation">
        <a class="tab" href="{{ route('payroll.index', $q) }}">Payroll</a>
        <a class="tab" aria-current="page" href="{{ route('payroll.packs', $q) }}">Per-pack preview</a>
            <a class="tab" href="{{ route('payroll.salesmen', $q) }}">Salesmen</a>
            <a class="tab" href="{{ route('payroll.distributor',$q) }}">Distributor sales</a>
    </nav>
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-kpi label="Incentive %" :value="fmt_rs($current, 2)" note="On invoices, in payroll" />
        <x-kpi :label="$paying ? 'Per-pack incentive' : 'Per-pack preview'" :value="fmt_rs($proposed, 2)" :note="$paying ? 'Added to the incentive %' : 'Eligible sales only'" />
        <x-kpi label="Eligible packs" :value="$count($eligible)" :note="$count($bonus).' bonus excluded'" />
        <x-kpi label="Held for review" :value="$held->count().' lines'" :note="$count($returns).' returned packs'" />
    </div>
    <section class="card gap-3" aria-labelledby="pack-start-h">
        <h2 id="pack-start-h" class="card-title">When payroll pays per pack</h2>
        <p class="m-0 text-sm">
            @if ($packsFrom)
                <b>From {{ $packsFrom->format('F Y') }}</b> payroll pays the invoice incentive % <b>plus</b> the per-pack incentive on direct sales and confirmed customer-wise sales. Earlier months pay the incentive % only.
            @else
                <b>Not started.</b> Payroll pays the invoice incentive % only. Choose a month to add the per-pack incentive to it from then on.
            @endif
        </p>
        @can('payroll.adjust')
            <form method="post" action="{{ route('payroll.packs.start', $q) }}" class="flex flex-wrap items-end gap-2 no-print">
                @csrf
                <label class="label min-w-0" for="pack-start">First month paid per pack
                    <input id="pack-start" type="month" name="starts" class="field mt-1" value="{{ old('starts', $packsFrom?->format('Y-m')) }}">
                </label>
                <button class="btn btn-primary" data-confirm="Add the per-pack incentive to payroll from this month? Open months from the chosen month are recalculated; closed months stay as paid.">Save start month</button>
                @if ($packsFrom)<button class="btn" name="starts" value="" data-confirm="Stop adding the per-pack incentive in every open month? Payroll goes back to the incentive % only.">Clear</button>@endif
            </form>
            <p class="m-0 text-[13px] text-muted">Before choosing a month, assign a medical rep to every distributor customer (and product, where reps share a customer), confirm that month’s files, and review held lines. A closed month cannot be chosen.</p>
        @endcan
    </section>
    <section class="card gap-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="card-title">Incentives by medical rep</h2>
            @if ($held->isNotEmpty())
                <a class="btn btn-sm" href="{{ route('payroll.packs', $q + ['review' => 1]) }}#sales">Review {{ $held->count() }} lines</a>
            @endif
        </div>
        <p class="text-sm text-muted">Direct sales plus confirmed customer sales. Distributor shipments, transfers and bonuses earn no pack incentive. Select a rep to see their products.</p>
        <details class="rounded-xl bg-sunk p-3 text-sm">
            <summary class="cursor-pointer font-semibold">{{ $confirmed }} files confirmed · {{ $missing->count() }} missing · {{ $estimated }} estimated rates</summary>
            @if ($missing->isNotEmpty())<p class="mt-2">Awaiting confirmation from {{ $missing->join(', ') }}.</p>@endif
            <p class="mt-2">Older lines without a saved pack rate use the dated product or global rate. Check stock already rewarded on a distributor shipment before switching payroll.</p>
        </details>
        @if ($lines->isEmpty())
            <p class="rounded-xl border border-line p-5 text-center">No direct sales or confirmed customer sales for {{ $period->format('F Y') }}.</p>
        @else
        <div class="hidden grid-cols-[2fr_repeat(6,minmax(0,1fr))] gap-2 rounded-xl bg-sunk px-3 py-3 text-right text-xs font-bold text-muted lg:grid">
            <span class="text-left">Medical rep</span><span>Direct packs</span><span>File packs</span><span>Sales at Ex-FP</span><span>Incentive % Rs</span><span>Per pack Rs</span><span>{{ $paying ? 'Total Rs' : 'Both Rs' }}</span>
        </div>
        @foreach ($reps as $row)
            <a class="grid grid-cols-3 items-center gap-2 rounded-xl border border-line p-3 text-right text-sm transition-colors hover:bg-sunk lg:grid-cols-[2fr_repeat(6,minmax(0,1fr))]" href="{{ route('payroll.packs', $q + ['rep'=>$row['id']]) }}#sales">
                <span class="col-span-3 text-left font-bold lg:col-span-1">{{ $row['name'] }} @if ($row['outside'])<small>Outside payroll</small>@endif</span>
                @foreach (['direct'=>'Direct packs', 'reported'=>'File packs', 'exfp'=>'Sales at Ex-FP', 'current'=>'Incentive % Rs', 'proposed'=>'Per pack Rs', 'total'=>$paying ? 'Total Rs' : 'Both Rs'] as $key => $label)
                    <span class="min-w-0 break-words {{ $key === 'proposed' ? 'font-bold text-ink' : 'text-ink' }}">
                        <small class="block text-muted lg:hidden">{{ $label }}</small>
                        {{ in_array($key,['direct','reported']) ? $count($row[$key]) : fmt_price($row[$key]) }}
                    </span>
                @endforeach
            </a>
        @endforeach
        @endif
    </section>
    <section id="salesmen" class="card gap-3">
        <h2 class="card-title">Salesman incentive</h2>
        <p class="text-sm text-muted">Record payments on the Salesmen tab. The same eligible packs, credited to the salesman assigned to each customer and product (Customers → Salesmen), at the product's salesman rate per pack.</p>
        @if ($salesmen['rows']->isEmpty())
            <p class="rounded-xl border border-line p-5 text-center">No packs credited to a salesman for {{ $period->format('F Y') }}.</p>
        @else
            <div class="table-wrap">
                <table class="data" data-cards="1 4">
                    <thead><tr><th scope="col">Salesman</th><th scope="col" class="r">Direct packs</th><th scope="col" class="r">File packs</th><th scope="col" class="r">Incentive</th></tr></thead>
                    <tbody>
                    @foreach ($salesmen['rows'] as $row)
                        <tr>
                            <td class="font-bold">{{ $row['name'] }}@if ($row['no_rate'])<small class="block text-warn">{{ $count($row['no_rate']) }} packs without a salesman rate</small>@endif</td>
                            <td class="r">{{ $count($row['direct']) }}</td>
                            <td class="r">{{ $count($row['reported']) }}</td>
                            <td class="r font-bold">{{ fmt_rs($row['amount'], 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><th scope="row">Total</th><td></td><td></td><td class="r font-bold">{{ fmt_rs($salesmen['total'], 2) }}</td></tr></tfoot>
                </table>
            </div>
        @endif
        @if ($salesmen['unassigned'])
            <p class="text-sm text-muted">{{ $count($salesmen['unassigned']) }} eligible packs have no salesman assigned.</p>
        @endif
    </section>
    <section id="sales" class="card scroll-mt-20 gap-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="card-title">{{ $selected['name'] ?? 'All reps' }} · Product details</h2>
            <form method="get" action="{{ route('payroll.packs') }}#sales" class="flex flex-wrap items-end gap-2">
                @foreach ($q as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                @if ($review)<input type="hidden" name="review" value="1">@endif
                <label class="label" for="details-rep">Medical rep</label>
                <select id="details-rep" name="rep" class="field min-h-9 w-auto py-1" data-autosubmit>
                    <option value="">All reps</option>
                    @foreach ($reps as $row)<option value="{{ $row['id'] }}" @selected($repId === (int) $row['id'])>{{ $row['name'] }}</option>@endforeach
                </select>
                <noscript><button class="btn btn-sm">Show</button></noscript>
            </form>
        </div>
        <p class="m-0 text-[13px] text-muted">Each line: packs × incentive per pack, and on direct invoices the incentive % on its Ex-FP value. Incentive % on invoices to distributors shows on the rep’s payslip.</p>
        <nav class="tabs" aria-label="Pack status">
            <a class="tab" href="{{ route('payroll.packs', $q + $filter) }}#sales" @unless ($review) aria-current="page" @endunless>All lines</a>
            <a class="tab" href="{{ route('payroll.packs', $q + $filter + ['review'=>1]) }}#sales" @if ($review) aria-current="page" @endif>Held for review</a>
        </nav>
        @if ($held->isNotEmpty())
            <p class="text-sm text-muted">Held lines earn no preview amount. A standalone return holds the same customer’s sales of that product for this month. Cancelled documents and their reversing credit notes cancel out.</p>
        @endif
        @forelse ($details as $line)
            <article class="grid gap-2 border-t border-line pt-3 text-sm md:grid-cols-[1.3fr_1fr_1fr_auto] md:items-center">
                <div class="min-w-0 break-words">
                    <strong>{{ $line['customer'] }}</strong>
                    <span class="block text-muted">{{ $line['source'] === 'Direct' ? 'Direct' : $line['distributor'] }} · {{ $line['reference'] }}</span>
                </div>
                <div><b>{{ $line['product'] }}</b><span class="block text-muted">{{ $line['rep'] }} · Ex-FP {{ fmt_price($line['exfp_price']) }}</span></div>
                <div>
                    {{ $count($line['units']) }} packs × {{ fmt_rs($line['rate'],2) }}
                    <small class="block text-muted">{{ $line['estimated'] ? 'Estimated rate' : 'Saved rate' }} · {{ fmt_rs($line['exfp'],2) }} Ex-FP</small>
                </div>
                @if ($line['reason'])
                    <span class="rounded-lg bg-sunk p-2 font-semibold text-warn">{{ $line['reason'] }}</span>
                @else
                    <span class="text-right">
                        <strong class="num block text-ink">{{ fmt_rs($line['amount'], 2) }}</strong>
                        <small class="block text-muted">{{ $line['percent_rate'] === null ? 'No incentive % · customer file' : 'Incentive % '.fmt_num($line['percent_rate'], 2).'% · '.fmt_rs($line['percent'], 2) }}</small>
                    </span>
                @endif
            </article>
        @empty
            <p class="text-muted">{{ $review ? 'No sales held for review.' : 'No product lines for this selection.' }}</p>
        @endforelse
        {{ $details->links() }}
    </section>
</x-layouts.app>
