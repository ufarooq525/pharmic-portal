<x-page-header title="Work board" :sub="$period->format('F Y').' · Review the items that still need attention.'">
    <x-refresh-button />
</x-page-header>
<div class="work-lanes">
    <section class="work-lane">
        <h2>To check <span>{{ count($actions) }}</span></h2>
        @if ($actions)
            <ul class="m-0 flex list-none flex-col gap-3 p-0">
                @foreach ($actions as $a)
                    @include('sales::_attention', ['icon' => $attnIcon])
                @endforeach
            </ul>
        @else
            <p>All file, customer and stock checks are complete.</p>
        @endif
    </section>
    @if ($collections !== null)
        <section class="work-lane">
            <h2>Collections <span>{{ $collections->count() }}</span></h2>
            @forelse ($collections->take(5) as $row)
                <div class="board-item">
                    <small>{{ $row['account']->sub() }}</small>
                    <b>{{ $row['account']->name() }}</b>
                    <span>{{ fmt_rs($row['balance']) }} due</span>
                    <div class="flex w-full flex-wrap items-center justify-between gap-2 border-t border-line pt-2 text-[13px]">
                        <a class="font-bold" href="{{ route('ledger.index', $q + ['account' => $row['account']->key(), 'year' => $period->year]) }}">Open statement</a>
                        @can('ledger.record')
                            <a class="btn btn-sm" href="{{ route('ledger.index', $q + ['account' => $row['account']->key()]) }}#pay-form" data-drawer="#pay-form" aria-label="Record payment for {{ $row['account']->name() }}">Record payment</a>
                        @endcan
                    </div>
                </div>
            @empty
                <p>No payments due for this month.</p>
            @endforelse
            <a class="workspace-link" href="{{ route('ledger.index', $q) }}">All accounts <x-icon name="arrow" :size="15" /></a>
        </section>
    @endif
    <section class="work-lane">
        <h2>Month end</h2>
        <a class="board-item" href="{{ route('workspace.close', $q) }}">
            <small>{{ $closedMonth ? 'Closed' : 'Open' }} · {{ $period->format('F Y') }}</small>
            <b>{{ $confirmed }} of {{ $files }} files confirmed</b>
            <strong>Review checklist <x-icon name="arrow" :size="15" /></strong>
        </a>
        @if ($user->can('payroll.view') && $user->visibleDistributorIds() === null)
            <a class="board-item" href="{{ route('payroll.index', $q) }}">
                <small>Medical reps</small><b>Check pay and incentives</b>
                <strong>Open payroll <x-icon name="arrow" :size="15" /></strong>
            </a>
        @endif
        <a class="board-item" href="{{ route('reports.show', $q) }}">
            <small>Reports</small><b>Review monthly figures</b>
            <strong>Open reports <x-icon name="arrow" :size="15" /></strong>
        </a>
    </section>
    @if ($recent !== null)
        <section class="work-lane">
            <h2>Recent invoices</h2>
            @include('sales::_recent')
            <a class="workspace-link" href="{{ route('invoices.index', $q) }}">All invoices <x-icon name="arrow" :size="15" /></a>
        </section>
    @endif
</div>
