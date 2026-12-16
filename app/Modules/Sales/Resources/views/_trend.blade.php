<figure class="m-0 flex flex-1 flex-col justify-end">
    <svg viewBox="0 0 600 206" class="trend-chart h-auto w-full" role="img" aria-label="Monthly sales at Ex-FP: {{ collect($trend)->map(fn ($m) => $m['label'].' '.fmt_rs($m['value']))->join(', ') }}">
        <defs>
            <linearGradient id="trend-fill" x1="0" x2="0" y1="0" y2="1">
                <stop offset="0%" stop-color="var(--sky-c2)" stop-opacity="0.3"/>
                <stop offset="100%" stop-color="var(--sky-c2)" stop-opacity="0"/>
            </linearGradient>
        </defs>
        @foreach ([36, 82, 129, 176] as $gy)
            <line x1="24" x2="576" y1="{{ $gy }}" y2="{{ $gy }}" stroke="var(--sky-hair)" stroke-width="1" @if ($gy !== 176) stroke-dasharray="4 5" @endif/>
        @endforeach
        @if ($hasTrend)
            <path d="{{ $area }}" fill="url(#trend-fill)"/>
            <polyline points="{{ $line }}" fill="none" stroke="var(--sky-c2)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
        @else
            <text x="300" y="110" text-anchor="middle" font-size="14" font-weight="600" fill="var(--sky-muted)">No confirmed sales in the last six months</text>
        @endif
        @foreach ($pts as $p)
            @php($isNow = $p['month'] === $period->format('Y-m'))
            <a href="{{ period_url($p['month']) }}" aria-label="Open {{ $p['label'] }}">
                @if ($hasTrend)
                    <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="{{ $isNow ? 7 : 5 }}" fill="{{ $isNow ? 'var(--sky-c2)' : 'var(--sky-surface)' }}" stroke="var(--sky-c2)" stroke-width="3"/>
                    <text x="{{ $p['x'] }}" y="{{ max(14, $p['y'] - 14) }}" text-anchor="middle" font-size="12" font-family="Roboto Mono, monospace" fill="{{ $isNow ? 'var(--sky-ink)' : 'var(--sky-muted)' }}" font-weight="{{ $isNow ? 600 : 400 }}">{{ $p['value'] > 0 ? fmt_num($p['value'] / 1000).'k' : '–' }}</text>
                @endif
                <text x="{{ $p['x'] }}" y="200" text-anchor="middle" font-size="12.5" font-weight="700" fill="{{ $isNow ? 'var(--sky-ink)' : 'var(--sky-muted)' }}" @if ($isNow) text-decoration="underline" @endif>{{ $p['label'] }}</text>
            </a>
        @endforeach
    </svg>
</figure>
