@props(['title', 'sub' => null])
{{-- Compact page header (the big banner is the dashboard's alone): section, title, one line of description and the page's main buttons. --}}
@php
    $route = (string) request()->route()?->getName();
    // Pages about one month show it in the header (the account and setup pages don't).
    $month = str_starts_with($route, 'account.') || str_starts_with($route, 'users.') || str_starts_with($route, 'company.') || str_starts_with($route, 'activity.') || str_starts_with($route, 'reps.') || str_starts_with($route, 'distributors.') || str_starts_with($route, 'aliases.') || str_starts_with($route, 'openings.')
        ? null : \App\Support\Period::fromRequest(request());
    $closed = $month && \App\Modules\Sales\Support\MonthLock::find($month) !== null;
    [$section, $icon] = \App\Modules\Access\Support\Navigation::heading(request());
@endphp
<header class="page-head">
    <div class="flex min-w-0 max-w-[80ch] flex-1 items-start gap-3.5">
        <span class="page-head-icon"><x-icon :name="$icon" :size="20" /></span>
        <div class="flex min-w-0 flex-col gap-0.5">
            <span class="flex flex-wrap items-center gap-2 text-[11.5px] font-bold uppercase tracking-[0.06em] text-muted">
                {{ $section }}
                {{-- The working month and whether it can still change: chosen once, in the sidebar --}}
                @if ($month)
                    <span class="rounded-full px-2 py-0.5 normal-case tracking-normal {{ $closed ? 'bg-sunk text-muted' : 'bg-soft text-softfg' }}">{{ $month->format('F Y') }} · {{ $closed ? 'Closed' : 'Open' }}</span>
                @endif
            </span>
            <h1 class="m-0 text-[23px] font-extrabold tracking-[-0.025em] sm:text-[26px]">{{ $title }}</h1>
            @if ($sub)
                <p class="m-0 text-[14px] text-muted">{{ $sub }}</p>
            @endif
        </div>
    </div>
    @if (trim($slot))
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</header>
