{{-- A report table: $columns (key => [label, kind]), $rows (a paginator), $totals, $empty (message). --}}
@php
    $format = fn ($value, $kind) => match (true) {
        $value === null || $value === '' => '–',
        in_array($kind, ['money', 'num'], true) => fmt_num($value),
        $kind === 'pct' => fmt_pct($value),
        default => $value,
    };
    $numeric = fn ($kind) => in_array($kind, ['num', 'money', 'pct'], true);
@endphp
        @if ($rows->isNotEmpty())
            <div class="table-wrap">
                <table class="data">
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
                                <td @class(['r' => $numeric($kind), 'font-semibold' => $loop->first])>{{ $format($row[$key] ?? null, $kind) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr>
                        @foreach ($columns as $key => [$label, $kind])
                            <td @class(['r' => $numeric($kind)])>{{ $loop->first ? ($rows->hasPages() ? 'Total, all pages' : 'Total') : ($totals[$key] !== null ? $format($totals[$key], $kind) : '') }}</td>
                        @endforeach
                    </tr>
                    </tfoot>
                </table>
            </div>
            {{ $rows->links() }}
        @else
            <x-empty>{{ $empty }}</x-empty>
        @endif
