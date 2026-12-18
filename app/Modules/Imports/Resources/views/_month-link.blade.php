<a @class(['btn btn-sm max-sm:w-full', 'btn-primary' => $suggested === $row && $confirmedFiles->isEmpty()]) href="{{ route('imports.index', ['period' => $row->sales_month]) }}">
    Open {{ \Carbon\CarbonImmutable::parse($row->sales_month.'-01')->format('F Y') }} · {{ $row->confirmed }} of {{ $row->received }} confirmed
</a>
