@php
    $month = ['period'=>$period->format('Y-m')];
    $dates = ['from'=>$range->from->toDateString(),'to'=>$range->to->toDateString()];
    $format = fn ($v) => fmt_rs(abs($v),2).($v < 0 ? ' Cr' : ' Dr');
    $byPerson = $rep !== null || $collector !== null;
    $repLabel = fn ($id) => $reps->get($id) ?? 'Unassigned';
    $hasRep = $rep !== null;
    $tabs = ['customers' => 'Customers', 'activity' => $collector !== null ? 'Receipts' : 'Activity'];
    if ($repSales) {
        $tabs['sales'] = 'Sales';
    }
    // Existing receipt and pagination links must still open the transactions, including collector 0.
    $default = $collector !== null || request()->has('page') ? 'activity' : 'customers';
    $requested = request()->query('view');
    $view = ! $hasRep ? 'activity' : (is_string($requested) && isset($tabs[$requested]) ? $requested : $default);
    $scope = array_filter(request()->only(['search','customer','collector','per_page']), fn ($v) => is_scalar($v) && filled($v));
    $context = $month + $dates + $scope + ['rep' => $rep];
    $title = $hasRep ? 'Medical rep ledger' : 'Direct sales statement';
    $filtered = $selected || filled($filters['search'] ?? null);
    $outstanding = request()->boolean('outstanding');
    $returnFilters = array_intersect_key($scope, array_flip(['search','collector','per_page']))
        + ['single' => $selected ? 1 : null, 'outstanding' => $outstanding ? 1 : null];
@endphp
<x-layouts.app :title="$hasRep ? $repLabel($rep).' · '.$title : $title">
    <x-page-header :title="$hasRep ? $repLabel($rep) : $title" :sub="($hasRep ? $title : 'Direct customers only').' · '.$range->label()">
        @if ($hasRep)
            <a class="btn" href="{{ route('ledger.direct', $month + $dates + $scope) }}">All reps</a>
        @else
            <a class="btn" href="{{ route('ledger.index',$month+['type'=>'distributor']) }}">Distributor ledgers</a>
        @endif
        <a class="btn" href="{{ route('ledger.index',$month+['type'=>'customer']) }}">Direct accounts</a>
        @include('ledger::_rep-pdf', [
            'pdfUrl' => route('ledger.direct', $context),
            'pdfNote' => $repSales ? 'Includes rep sales, all matching customers (including settled accounts) and filtered activity.' : 'Includes all pages of filtered activity.',
        ])
    </x-page-header>
    <button type="button" class="btn register-filter-toggle" aria-controls="register-filters" aria-expanded="false">
        Filters @if ($view !== 'sales' && $filtered) · {{ $selected?->name ?? $filters['search'] }} @endif
        @if ($view === 'activity' && $collector !== null) · {{ $collectors->get($collector, 'Unknown collector') }} @endif
        <span aria-hidden="true">▾</span>
    </button>
    <form id="register-filters" method="get" action="{{ route('ledger.direct') }}" class="card rep-filters rep-{{ $view }}" aria-label="Ledger filters">
        <input type="hidden" name="period" value="{{ $month['period'] }}">
        @if ($hasRep)
            <input type="hidden" name="view" value="{{ $view }}">
            @if ($outstanding)<input type="hidden" name="outstanding" value="1">@endif
        @endif
        @if ($view === 'sales')
            @foreach (['customer', 'search'] as $key)
                @isset($scope[$key])<input type="hidden" name="{{ $key }}" value="{{ $scope[$key] }}">@endisset
            @endforeach
        @elseif ($selected)
            <input type="hidden" name="customer" value="{{ $selected->id }}">
            <div class="min-w-0 wrap-anywhere" data-account><b class="block">{{ $selected->billingLabel() }}</b>
                <a class="font-bold" href="{{ request()->fullUrlWithoutQuery(['customer','search','page']) }}">All direct customers</a></div>
        @else
            <label class="label min-w-0">Customer
                <input class="field mt-1" type="search" name="search" maxlength="150" value="{{ $filters['search'] ?? '' }}" placeholder="Name, code or area">
            </label>
        @endif
        <label class="label min-w-0">Medical rep
            <select name="rep" class="field mt-1" data-search>
                <option value="">All reps</option>
                @foreach ([0=>'Unassigned']+$reps->all() as $id=>$name)
                    <option value="{{ $id }}" @selected((string)$id===(string)$rep)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        @if ($view === 'activity')
        <label class="label min-w-0">Collected by
            <select name="collector" class="field mt-1">
                <option value="">All activity</option>
                @foreach ([0=>'Unknown collector']+$collectors->all() as $id=>$name)
                    <option value="{{ $id }}" @selected((string)$id===(string)$collector)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        @elseif ($collector !== null)
            <input type="hidden" name="collector" value="{{ $collector }}">
        @endif
        @foreach ($dates as $key=>$date)
            <div class="min-w-0">
                <label for="direct-{{ $key }}" class="label">{{ ucfirst($key) }}</label>
                <input id="direct-{{ $key }}" type="date" name="{{ $key }}" value="{{ $date }}" class="field mt-1" required>
            </div>
        @endforeach
        <div class="rep-apply">
            <button class="btn btn-primary">{{ $hasRep ? 'Apply filters' : 'Show statement' }}</button>
            @if ($hasRep || $filtered || $collector !== null || request()->filled('from'))
                <a href="{{ route('ledger.direct', $month + ['rep'=>$rep,'view'=>$hasRep ? $view : null]) }}">Reset filters</a>
            @endif
        </div>
    </form>

    @if ($hasRep)
        <nav class="tabs rep-tabs" aria-label="Medical rep ledger">
            @foreach ($tabs as $key => $label)
                <a class="tab" href="{{ route('ledger.direct', $context + ['view'=>$key, 'outstanding'=>$outstanding ? 1 : null]) }}" @if ($view === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @if ($repSales && $repSales['partial'] && ($view === 'sales' || ($view === 'customers' && ! $filtered)))
            <p class="m-0 rounded-xl bg-warn-soft px-4 py-3 text-sm text-warn">Distributor files cover whole months. {{ implode(', ', $repSales['partial']) }} {{ count($repSales['partial']) === 1 ? 'is' : 'are' }} left out of sales for these dates.</p>
        @endif
    @endif

    @if ($view === 'customers')
        @include('ledger::_rep-customers')
    @elseif ($view === 'sales')
        @include('ledger::_rep-sales')
    @else
        @include('ledger::_direct-activity')
    @endif
</x-layouts.app>
