@php
    $b = $business;
    $range = $b['range'];
    $dates = $range->from->format('j M Y').' – '.$range->to->format('j M Y');
    $asOf = $range->to->format('j M Y');
    $start = \Carbon\CarbonImmutable::parse(config('pharmic.go_live'));
    $partial = !$range->to->isLastOfMonth();
    $report = $q + ['range' => $range->preset];
    $repQuery = $report + ['whole_files' => 1];
    $profitQuery = $report + ['type' => 'profit'];
    $sales = $b['sales'];
    $team = $b['credited'];
    $moneyText = fn ($n) => $n === null ? 'Needs review' : fmt_rs($n, 2);
    $percent = fn ($n) => $n === null ? '—' : fmt_pct($n, 2);
    $claims = $b['discountClaims'] + $b['bonusClaims'];
    $topics = [
        'sales' => ['trend', 'Company sales', $moneyText($b['salesTotal']['value_tp']), 'Direct invoices + distributor files less '.\App\Modules\Sales\Support\DistributorDiscount::PERCENT.'%', 'How much have we sold?'],
        'profit' => ['profit', 'Gross profit', $moneyText($b['profitTotal']['profit']), $b['profitTotal']['flagged'] ? $b['profitTotal']['flagged'].' lines with missing rates' : 'Margin '.$percent($b['profitTotal']['margin']).' · direct and distributor customers', 'How much gross profit have we made?'],
        'collections' => ['cash', 'Payments received', $moneyText($b['collected']), 'Claims excluded · '.$moneyText($claims), 'How much money have we collected?'],
        'balances' => ['wallet', 'Outstanding', $moneyText($b['outstanding']), 'To collect from '.fmt_num($b['owing']).' '.str('account')->plural($b['owing']), 'Who still owes us money?'],
        'reps' => ['people', 'Rep sales', $moneyText($team['net']), fmt_num($team['bought']).' distinct '.str('buyer')->plural($team['bought']).' · separate from turnover', 'How are our medical reps performing?'],
        'stock' => ['warehouse', 'Inventory', fmt_num($b['packs']).' packs', 'Stock value at cost · '.$moneyText($b['value']), 'How much inventory do we have?'],
    ];
    $company = \App\Support\Company::get();
@endphp
<section class="biz" aria-label="Business overview" data-business>
    <header class="biz-header">
        @if ($present)
            <div class="biz-brand"><img src="{{ $company->markUrl() }}" alt=""><div><h1 class="biz-company">{{ $company->name }}</h1><small>Business review · {{ $dates }}</small></div></div>
            <div class="biz-actions no-print">
                <button type="button" class="btn" data-biz-print><x-icon name="printer" /> Print / PDF</button>
                <a class="btn" data-no-soft href="{{ route('dashboard', $report) }}">Exit review <x-icon name="x" /></a>
            </div>
        @else
            <div>
                <div class="eyeline">{{ $closedMonth ? $period->format('F Y').' is closed' : $period->format('F Y').' at a glance' }}</div>
                <h1 id="dash-h">Welcome back, {{ str($user->name)->before(' ') }}.</h1>
            </div>
            <div class="biz-actions">
                <nav aria-label="Business overview dates">
                    @foreach (['month'=>'Month', 'ytd'=>'Calendar YTD', 'fytd'=>'Financial YTD'] as $key=>$label)
                        <a href="{{ route('dashboard', $q + ['range'=>$key]) }}" @if ($range->preset===$key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
                <a class="btn btn-primary" data-no-soft href="{{ route('dashboard', $report + ['present'=>1]) }}"><x-icon name="chart" /> Present overview</a>
            </div>
        @endif
    </header>
    <div class="biz-dates">
        @unless ($present)
            <span><x-icon name="clock" :size="16" /> {{ $dates }} · Closing balances and stock</span>
            <a class="workspace-link" data-topic="flow" href="#biz-flow">Business workflow <x-icon name="arrow" :size="15" /></a>
        @endunless
        @if ($range->from->lt($start))
            <strong>Incomplete history · Portal records start in {{ $start->format('F Y') }}.</strong>
        @endif
        @if ($partial)
            <strong>Partial month · Rep sales exclude {{ $range->to->format('F') }} distributor files.</strong>
        @endif
        @if ($user->visibleDistributorIds() !== null)
            <strong>Sales and accounts cover your distributors only. Inventory is company-wide.</strong>
        @endif
    </div>
    @unless ($present)
        <nav class="biz-grid" aria-label="Explore the figures">
            @foreach ($topics as $key=>[$icon, $label, $value, $hint])
                <a class="biz-tile grid" href="#biz-{{ $key }}" data-topic="{{ $key }}">
                    <span><i><x-icon :name="$icon" :size="19" /></i>{{ $label }}<x-icon name="arrow" :size="16" /></span>
                    <strong>{{ $value }}</strong><small>{{ $hint }}</small>
                </a>
            @endforeach
        </nav>
    @else
        <nav class="biz-pager no-print" aria-label="Presentation slides">
            <button class="btn" type="button" data-step="-1" aria-label="Previous slide"><x-icon name="arrow" /></button>
            <div>
                <a href="#biz-flow" data-topic="flow">Workflow</a>
                @foreach ($topics as $key=>[, $label])
                    <a href="#biz-{{ $key }}" data-topic="{{ $key }}">{{ $label }}</a>
                @endforeach
            </div>
            <span aria-live="polite" data-counter></span>
            <button class="btn btn-primary" type="button" data-step="1">Next <x-icon name="arrow" /></button>
        </nav>
    @endunless

    <section class="biz-panel" id="biz-flow" tabindex="-1" aria-label="Business workflow">
        <div class="biz-lead">
            <div class="eyeline">Business workflow · {{ $period->format('F Y') }}</div>
            <h2>From stock to payment</h2>
            <p>Follow the goods, then the money. A distributor’s customer file tells us who sold the products.</p>
        </div>
        @include('sales::_business-flow')
    </section>
    @foreach ($topics as $key=>[$icon, $label, $value, $hint, $question])
        <section class="biz-panel" id="biz-{{ $key }}" tabindex="-1" aria-label="{{ $label }}">
            <div class="biz-lead">
                @if ($present)<span class="biz-paper">{{ $company->name }} · {{ $dates }}</span>@endif
                <div class="eyeline">{{ $label }} · {{ in_array($key, ['stock','balances']) ? 'At '.$asOf : $dates }}</div>
                <h2>{{ $question }}</h2>
                <strong>{{ $value }}</strong>
                <p>{{ $hint }}</p>
            </div>
            <div class="biz-detail">
                @include('sales::_business-'.$key)
            </div>
        </section>
    @endforeach
</section>
