@php
    $held = collect($atDistributors['products'])->only($rows->pluck('id')->all());
    $ours = $rows->sum('closing');
    $theirs = $held->sum('packs');
    $gaps = $held->sum('unknown');
    $count = $atDistributors['distributors'];
    $hasFigures = $held->sum('reported') + $held->sum('expected') > 0;
    $canOpenStock = auth()->user()->can('dashboard.view');
    $packs = fn ($value) => fmt_num($value, (float) $value == (int) $value ? 0 : 2);
@endphp
<div class="grid grid-cols-2 gap-3 max-[359px]:grid-cols-1 sm:grid-cols-3">
    <x-kpi label="Our stock" :value="$packs($ours)" note="closing packs" />
    <x-kpi :label="$selected ? 'At distributor' : 'At distributors'" :value="$hasFigures ? $packs($theirs) : 'Unknown'"
        :note="$selected?->name ?? $count.' '.str('distributor')->plural($count)" />
    <x-kpi :label="$selected ? 'Combined stock' : 'Total in the market'" :value="$packs($ours + $theirs)"
        :note="$gaps ? 'known packs only' : 'including bonus'" class="max-sm:col-span-full" />
</div>
<p class="m-0 text-sm text-muted">
    <b>Reported</b> comes from a verified stock report. <b>Calculated</b> uses opening stock, net deliveries and confirmed sales.
    @if ($gaps)<b>Unknown</b> quantities are excluded from totals. Expand them to see what’s missing.@endif
</p>
<div class="table-wrap">
    <table class="data" data-cards="1 2 3 4 5" aria-label="Closing packs by product and distributor">
        <thead><tr>
            <th scope="col">Product</th>
            <th scope="col" class="r">Our stock</th>
            <th scope="col" class="r">{{ $selected ? 'At distributor' : 'At distributors' }}</th>
            <th scope="col" class="r">Total</th>
            <th scope="col">Packs by distributor</th>
        </tr></thead>
        <tbody>
        @foreach ($rows as $row)
            @php
                $id = $row['id'];
                $summary = $held[$id];
                [$known, $unknown] = collect($atDistributors['breakdown'][$id])->partition(fn ($line) => $line['packs'] !== null);
            @endphp
            <tr>
                <td class="font-bold">{{ $row['name'] }}<small class="block font-normal text-muted">{{ $row['code'] }}</small></td>
                <td class="r">{{ $packs($row['closing']) }}</td>
                <td class="r font-bold">{{ $known->isEmpty() ? 'Unknown' : $packs($summary['packs']) }}</td>
                <td class="r font-extrabold">{{ $packs($row['closing'] + $summary['packs']) }}</td>
                <td class="card-field">
                    <div class="grid gap-1.5 text-[13px]">
                        @foreach ($known as $key => $line)
                            <div class="grid grid-cols-[minmax(0,1fr)_auto_auto] items-center gap-x-2 gap-y-1 max-[390px]:grid-cols-[minmax(0,1fr)_auto]">
                                <span class="min-w-0 wrap-anywhere">
                                    @if ($canOpenStock)
                                        <a href="{{ route('sales.stock', $q + ['distributor' => $key]) }}">{{ $line['name'] }}</a>
                                    @else
                                        {{ $line['name'] }}
                                    @endif
                                </span>
                                <x-chip class="justify-self-start max-[390px]:row-start-2" :tone="$line['source'] === 'reported' ? 'ok' : 'info'">{{ $line['source'] === 'reported' ? 'Reported' : 'Calculated' }}</x-chip>
                                <strong class="num min-w-12 text-right max-[390px]:col-start-2 max-[390px]:row-start-1">{{ $packs($line['packs']) }}</strong>
                            </div>
                        @endforeach
                        @if ($unknown->isNotEmpty())
                            <details @if ($selected || request()->boolean('print')) open @endif>
                                <summary class="cursor-pointer py-1 font-semibold text-warn">{{ $unknown->count() }} unknown</summary>
                                @foreach ($unknown as $line)
                                    <div class="flex flex-wrap justify-between gap-x-2 py-1">
                                        <span>{{ $line['name'] }}</span>
                                        <span class="text-muted">{{ $line['missing'] }}</span>
                                    </div>
                                @endforeach
                            </details>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr>
            <td>{{ $gaps ? 'Total · known packs' : 'Total' }}</td>
            <td class="r">{{ $packs($ours) }}</td>
            <td class="r">{{ $hasFigures ? $packs($theirs) : 'Unknown' }}</td>
            <td class="r">{{ $packs($ours + $theirs) }}</td><td></td>
        </tr></tfoot>
    </table>
</div>
