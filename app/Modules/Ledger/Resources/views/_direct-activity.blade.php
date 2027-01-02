<div class="direct-stats grid grid-cols-2 gap-3 sm:grid-cols-3">
    <x-kpi label="Opening balance" :value="$format($totals->opening ?? 0)" :note="$selected ? $selected->name : 'Across selected customers'" />
    <x-kpi label="Closing balance" :value="$format($totals->closing ?? 0)" note="Includes claims and advances" />
    <x-kpi class="max-sm:col-span-2" :label="$rep !== null ? 'Due · '.$repLabel($rep) : 'Unpaid invoices'" :value="fmt_rs(($share ?? $shares->sum())/100,2)" :note="'Through '.$range->to->format('d M Y')" />
</div>

@if ($shares->sum() > 0)
    <details class="rounded-2xl border border-line bg-surface p-4">
        <summary class="cursor-pointer font-bold">Unpaid invoices by rep · {{ $range->to->format('d M Y') }}</summary>
        <p class="text-muted">All open invoices for these customers through this date, including earlier months. Choose a rep to see their activity.</p>
        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($shares->sortDesc() as $id=>$amount)
                @if ($amount > 0)
                    <a class="flex flex-wrap justify-between gap-1 rounded-xl border border-line p-3" href="{{ request()->fullUrlWithQuery(['view'=>'customers','rep'=>$id,'collector'=>null,'page'=>null]) }}">
                        <span>{{ $repLabel($id) }}</span><b>{{ fmt_rs($amount/100,2) }}</b>
                    </a>
                @endif
            @endforeach
        </div>
    </details>
@endif
<section class="card" id="direct-activity">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="card-title">{{ $collector !== null ? 'Receipts' : 'Account activity' }} · {{ $activity->total() }}</h2>
        <span class="text-muted text-[13px]">Dr means due · Cr means in credit</span>
    </div>
    @if ($byPerson)<p class="m-0 text-sm font-semibold">Opening, closing and running balances include all transactions for the selected customers. @if ($collector !== null)Only receipts for the selected collector are listed.@endif</p>@endif
    <p class="m-0 text-muted text-[13px]">Invoice amounts include tax. A rep’s share falls when a receipt is matched. Opening balances, claims, unlinked returns and unmatched payments stay on the account.</p>
    @if ($activity->isNotEmpty())
        <div class="table-wrap">
            <table class="data" data-cards="1 2 3 4 5 6 7">
                <thead><tr>
                    <th>Customer</th><th>Date / reference</th><th>Rep share (Rs)</th><th>Collector</th>
                    <th class="r">Debit</th><th class="r">Credit</th><th class="r">Customer balance</th>
                </tr></thead>
                <tbody>
                @foreach ($activity as $line)
                    @php
                        $isBill = (int) $line->source === 0;
                        $parts = ($isBill ? $sales : $cash)->get($line->entry_id,collect());
                        $unmatched = $line->entry_type === 'payment' ? round(-$line->amount-$parts->sum('paisa')/100,2) : 0;
                    @endphp
                    <tr>
                        <td><a class="font-bold" href="{{ route('ledger.index',$month+$dates+['account'=>'c:'.$line->customer_id]) }}">{{ $line->name }}</a>
                            <small class="block text-muted">{{ $line->area }}</small>
                            @if ($hasRep)
                                <a class="block text-[13px]" href="{{ route('ledger.rep-customer', [$rep, $line->customer_id] + $month + $dates + $returnFilters + ['activity'=>1, 'page'=>$activity->currentPage()]) }}">Rep ledger</a>
                            @endif
                        </td>
                        <td>{{ \Carbon\CarbonImmutable::parse($line->posted)->format('d-m-Y') }}
                            <span class="block text-[13px]">{{ \App\Modules\Ledger\Repositories\LedgerRepository::TYPES[$line->entry_type] }}</span>
                            @if ($isBill && auth()->user()->can('invoices.view'))
                                <a class="font-bold" href="{{ route('invoices.print',$line->entry_id) }}" target="_blank" rel="noopener">{{ $line->reference }}</a>
                            @else
                                <b>{{ $isBill ? $line->reference : 'Entry #'.$line->entry_id.' '.$line->reference }}</b>
                            @endif
                            <small class="block text-muted">Created {{ fmt_timestamp($line->created_at) }}</small>
                        </td>
                        <td>
                            @foreach ($parts as $part)
                                <span @class(['block','font-bold'=> $rep!==null && (int)$rep===(int)$part->rep_id])>{{ $repLabel($part->rep_id) }} · {{ fmt_num($isBill ? $part->amount : $part->paisa/100,2) }}</span>
                            @endforeach
                            @if ($unmatched > 0)<span class="text-warn">Unmatched · {{ fmt_num($unmatched,2) }}</span>
                            @elseif ($parts->isEmpty()) Account only @endif
                        </td>
                        <td>{{ $line->entry_type === 'payment' ? $collectors->get($line->collector_id,'Unknown') : '—' }}</td>
                        <td class="r">{{ $line->amount > 0 ? fmt_num($line->amount,2) : '—' }}</td>
                        <td class="r text-ok">{{ $line->amount < 0 ? fmt_num(-$line->amount,2) : '—' }}</td>
                        <td class="r font-bold">{{ $format($line->balance) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $activity->links() }}
    @else
        <x-empty>No matching direct transactions in this period.</x-empty>
    @endif
</section>
