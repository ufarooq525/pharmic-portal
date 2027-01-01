{{-- A report table: $columns (key => [label, kind]), $rows (a paginator), $totals, $empty (message). --}}
@php
    // Keep Created as a separate CSV field, but stack both dates on screen and in print.
    $pairedDates = isset($columns['date'], $columns['created']);
    if ($pairedDates) {
        unset($columns['created']);
    }
    $format = fn ($value, $kind) => match (true) {
        $value === null || $value === '' => '',
        $kind === 'diff' => ($value > 0 ? '+' : ($value < 0 ? '−' : '')).fmt_num(abs($value)),
        $kind === 'money' => fmt_price($value),
        $kind === 'num' => fmt_num($value),
        $kind === 'pct' => fmt_pct($value),
        default => $value,
    };
    $numeric = fn ($kind) => in_array($kind, ['num', 'money', 'pct', 'diff'], true);
@endphp
        @if ($rows->isNotEmpty())
            <div class="table-wrap">
                <table @class(['data', 'sm:[&_th]:px-1.5 sm:[&_td]:px-1.5' => $pairedDates]) data-cards="{{ $cardColumns ?? '1 2 last' }}">
                    <thead>
                    <tr>
                        @foreach ($columns as [$label, $kind])
                            <th scope="col" @class(['r' => $numeric($kind)])>{{ $label }}</th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            @foreach ($columns as $key => [$label, $kind])
                                @if ($key === 'date' && isset($row['created']))
                                    <td class="whitespace-nowrap font-semibold">
                                        {{ $row['date'] }}
                                        <span class="block text-[12px] font-normal text-muted">Created<br class="hidden sm:block"> {{ $row['created'] }}</span>
                                    </td>
                                @elseif ($loop->first && isset($row['_missing']))
                                    <td class="font-semibold">{{ $row[$key] }}<small class="block text-muted">{{ $row['_missing'] }}</small></td>
                                @elseif (isset($row['_missing']) && $numeric($kind) && ! isset($row[$key]))
                                    <td class="r text-muted">—</td>
                                @else
                                    <td @class(['r' => $numeric($kind), 'font-semibold' => $loop->first, 'text-bad' => $kind === 'diff' && ($row[$key] ?? 0) < 0])>{{ $format($row[$key] ?? null, $kind) }}</td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr>
                        @foreach ($columns as $key => [$label, $kind])
                            <td @class(['r' => $numeric($kind)])>{{ $loop->first ? ($rows->hasPages() ? ($totalsLabel ?? 'Total').', all pages' : ($totalsLabel ?? 'Total')) : ($totals[$key] !== null ? $format($totals[$key], $kind) : '') }}</td>
                        @endforeach
                    </tr>
                    </tfoot>
                </table>
            </div>
            {{ $rows->links() }}
        @else
            <x-empty>{{ $empty }}</x-empty>
            <div class="flex flex-wrap gap-2">
                @if (isset($type) && $type === 'stock')
                    @can('stock.view')<a class="btn" href="{{ route('inventory.index') }}">Check stock</a>@endcan
                @elseif (isset($type) && $type === 'aging')
                    @can('ledger.view')<a class="btn" href="{{ route('ledger.index') }}">Open ledger</a>@endcan
                @elseif (auth()->user()->can('invoices.view') && auth()->user()->can('invoices.issue'))
                    <a class="btn" href="{{ route('invoices.index', ['period' => $period->format('Y-m'), 'new' => 1]) }}">Create invoice</a>
                @endif
                @if (isset($type))
                    <a class="btn" href="{{ route('reports.show', ['type' => $type, 'range' => 'year']) }}">View this year</a>
                @endif
            </div>
        @endif
