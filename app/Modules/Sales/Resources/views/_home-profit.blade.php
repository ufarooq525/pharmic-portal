@php
    $current = last($months);
    $reportUrl = fn ($point) => route('reports.show', [
        'type' => 'profit', 'period' => $point['month'], 'range' => 'month',
        'group' => $point['flagged'] ? 'items' : 'product',
    ]);
    $values = array_filter(array_column($months, 'profit'), 'is_numeric');
    $low = min([0, ...$values]);
    $high = max([0, ...$values]);
    $span = ($high - $low) ?: 1;
    $axis = round(-$low / $span * 100, 4);
    $amount = fn ($point) => match (true) {
        ! $point['documents'] => 'No invoices',
        $point['flagged'] > 0 => 'Review prices',
        default => fmt_rs($point['profit'], 2),
    };
@endphp
<section class="card home-profit" id="home-profit" aria-labelledby="profit-h">
    <div class="profit-intro">
        <h2 id="profit-h" class="card-title">Gross profit</h2>
        <p class="text-sm text-muted">{{ $current['name'] }}</p>
        <strong @class(['profit-amount', 'text-bad' => $current['profit'] < 0])>{{ $amount($current) }}</strong>
        @if ($current['flagged'])
            <p class="text-sm">{{ $current['flagged'] }} {{ Str::plural('line', $current['flagged']) }} missing cost or Ex-FP</p>
        @elseif ($current['margin'] !== null)
            <p class="text-sm font-semibold">{{ fmt_pct($current['margin'], 2) }} margin</p>
        @endif
        <p class="text-sm text-muted">Ex-FP less cost on billed packs, after returns and credit notes.</p>
        <a class="workspace-link" href="{{ $reportUrl($current) }}">{{ $current['flagged'] ? 'Review invoice lines' : 'View profit report' }} <x-icon name="arrow" :size="15" /></a>
    </div>
    <figure class="m-0 min-w-0">
        <figcaption class="flex flex-wrap justify-between gap-1 text-sm">
            <b>Monthly gross profit</b>
            <span class="text-muted">Company invoices only</span>
        </figcaption>
        <div class="profit-bars" style="--zero: {{ $axis }}%">
            @foreach ($months as $point)
                @php
                    $value = $point['profit'];
                    $length = round(abs($value ?? 0) / $span * 100, 4);
                @endphp
                <a @class(['grid profit-bar', 'is-current' => $loop->last, 'is-loss' => $value < 0])
                   data-month="{{ $point['month'] }}" href="{{ $reportUrl($point) }}"
                   aria-label="{{ $point['name'] }} · {{ $amount($point) }} · Open profit report">
                    <time datetime="{{ $point['month'] }}">{{ $point['label'] }}</time>
                    <span class="profit-track" aria-hidden="true">
                        @if ($value !== null && $value != 0)
                            <i style="width: {{ $length }}%"></i>
                        @endif
                    </span>
                    <span @class(['text-muted' => $value === null, 'text-bad' => $value < 0])>{{ $amount($point) }}</span>
                </a>
            @endforeach
        </div>
    </figure>
</section>
