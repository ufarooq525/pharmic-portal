@props(['title', 'description' => null])
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ config('pharmic.brand') }}</title>
    <meta name="description" content="{{ $description ?? config('pharmic.brand').' distribution portal for stock, sales, taxes and reports.' }}">
    {{-- Private portal: never indexed by search or AI answer engines (also sent as an X-Robots-Tag header). --}}
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#10243e" media="(prefers-color-scheme: dark)">
    <meta name="portal-user" content="{{ auth()->id() }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.icons')
    <script>
        {{-- Set the theme before first paint so dark mode never flashes white. --}}
        (function () {
            var t = null;
            try { t = localStorage.getItem('pharmic-theme'); } catch (e) {}
            if (!t) t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            document.documentElement.dataset.theme = t;
            document.documentElement.classList.add('js');
            try { if (localStorage.getItem('pharmic-sidebar') === 'collapsed') document.documentElement.classList.add('sb-collapsed'); } catch (e) {}
        })();
    </script>
    @include('partials.view-transition-guard')
    {{-- Speed: browsers that support it fetch a page while the pointer rests on its link (Chrome, Edge).
         Unlike <link rel=prefetch>, a page loaded this way still gets the cross-page fade. Downloads and logout are never fetched early. --}}
    <script type="speculationrules">
        {"prefetch": [{"where": {"and": [{"href_matches": "/*"}, {"not": {"or": [{"href_matches": "/*/file"}, {"href_matches": "/*/export"}, {"href_matches": "/*/print"}, {"href_matches": "/*/payslip"}, {"href_matches": "/*/template"}, {"href_matches": "/logout"}]}}, {"not": {"selector_matches": "[data-drawer], [download], [target]"}}]}, "eagerness": "moderate"}]}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="{{ asset('document-share.js') }}" defer></script>
</head>
<body @if (request()->boolean('print')) data-print @endif>
<div id="page-loader" class="page-loader" role="progressbar" aria-label="Loading" aria-hidden="true"></div>
{{-- Shown while page data loads in the background (navigation, search, refresh, saving) --}}
<div id="fetch-pill" class="fetch-pill" role="status" hidden><span class="spinner" aria-hidden="true"></span> Loading…</div>
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-surface focus:px-4 focus:py-2">Skip to content</a>

@php
    $user = auth()->user();
@endphp

<div class="flex min-h-screen">
    {{-- Sidebar: fixed on wide screens, slides in from the left on phones and tablets --}}
    <aside id="sidebar" class="sidebar" aria-label="Main">
        <div class="sb-head flex items-center justify-between gap-1 px-2 pb-2 pt-1">
            <a href="{{ route('dashboard') }}" aria-label="{{ config('pharmic.brand') }} dashboard" class="flex items-center gap-2.5 text-ink no-underline">
                <x-brand />
            </a>
            <button type="button" class="icon-btn sb-toggle hidden lg:inline-flex" data-sidebar-collapse aria-pressed="false" aria-label="Collapse menu" title="Collapse menu">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2.5"/><path d="M9 4v16"/><path class="sb-chevron" d="m15.5 10-2 2 2 2"/></svg>
            </button>
            <button type="button" class="icon-btn lg:hidden" data-sidebar-close aria-label="Close menu">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        </div>


        @include('partials.sidebar-pages')

        <div class="flex flex-col gap-2 border-t border-line px-1 pt-3">
            <div class="sb-user flex items-center gap-2.5 rounded-[14px] bg-sunk px-3 py-2.5" title="{{ $user->name }} · {{ $user->roleLabel() }}">
                <span class="flex size-9 flex-none items-center justify-center rounded-full bg-seg text-[13px] font-extrabold text-nav" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                <span class="sb-label flex min-w-0 flex-1 flex-col leading-tight"><b class="truncate text-[13.5px]">{{ $user->name }}</b><span class="text-[13px] text-muted">{{ $user->roleLabel() }}</span></span>
                <a href="{{ route('account.show') }}" class="icon-btn" title="My account: change password" aria-label="My account" data-drawer="#password-form">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 9.2-9.2M17 6l3 3M14 9l2 2"/></svg>
                </a>
                <form method="post" data-lock-offline action="{{ route('logout') }}">
                    @csrf
                    <button class="icon-btn" aria-label="Log out" title="Log out">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17-5-5 5-5"/><path d="M5 12h12"/></svg>
                    </button>
                </form>
            </div>
        </div>
    </aside>
    <div class="sidebar-backdrop" data-sidebar-close aria-hidden="true"></div>

    <div class="flex min-w-0 flex-1 flex-col" data-workspace>
        <header class="workspace-bar">
            <div class="flex min-w-0 items-center gap-2">
            <button type="button" class="icon-btn lg:hidden" data-sidebar-open aria-controls="sidebar" aria-expanded="false" aria-label="Open menu">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
            <span class="lg:hidden"><x-brand compact /></span>
            <img class="hidden h-9 max-w-32 rounded-lg bg-white p-1 object-contain lg:block" src="{{ \App\Support\Company::get()->markUrl() }}" alt="{{ \App\Support\Company::get()->name }}">
            <strong class="hidden truncate text-base xl:block">{{ \App\Support\Company::get()->name }}</strong>
            </div>
            @canany(['customers.view', 'invoices.view', 'products.view', 'stock.view'])
                <button class="btn quick-find" type="button" data-find-open aria-label="Search portal" aria-keyshortcuts="Control+k Meta+k">
                    <x-icon name="file-search" :size="18" /><span>Search</span><kbd>Ctrl K</kbd>
                </button>
            @endcanany
            <div class="workspace-actions">
                <form method="get" action="{{ url()->current() }}" data-swap="period-form" class="working-month">
                @foreach (request()->except(['period', 'page', 'new', 'kind', 'edit', 'add', 'entries_page', 'duplicate']) as $key => $value)
                    @if (is_string($value))
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <label for="period" class="sr-only">{{ request()->routeIs('payroll.*') ? 'Payroll month' : 'Working month' }}</label>
                <x-icon name="clock" :size="16" />
                <input id="period" name="period" type="month" value="{{ $period->format('Y-m') }}" class="min-h-8 min-w-0 cursor-pointer border-0 bg-transparent px-0 font-bold text-ink" data-autosubmit>
                <noscript><button class="btn btn-sm">Go</button></noscript>
            </form>
                <button type="button" class="btn mode-button" data-theme-toggle aria-pressed="false" title="Light / dark mode">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/></svg>
                <span class="max-sm:sr-only" data-theme-label>Dark mode</span>
            </button>
                @include('partials.quick-actions', ['period' => $working])
            </div>
        </header>

        <main id="main" class="mx-auto flex w-full max-w-[1540px] flex-col gap-5 px-4 pb-14 pt-4 sm:px-7 lg:px-10 lg:pt-5">
            @if (session('weak_password'))
                <div role="note" class="password-note bg-bad-soft text-bad">
                    <span>Default password in use</span>
                    <a href="{{ route('account.show') }}" data-drawer="#password-form" >Change password</a>
                </div>
            @endif
            @php($closedMonth = isset($period) ? \App\Modules\Sales\Support\MonthLock::find($period) : null)
            @if ($closedMonth && ! request()->routeIs('dashboard', 'workspace.close'))
                <div role="note" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-ok-soft px-4 py-3 font-semibold text-ok">
                    <span>{{ $period->format('F Y') }} is closed, so its figures can’t be changed.</span>
                    @can('months.close')<a href="{{ route('workspace.close', ['period' => $period->format('Y-m')]) }}#month-lock" class="btn btn-sm">Review month</a>@endcan
                </div>
            @endif
            @if (! request()->routeIs('payroll.*') && $period->lt(today()->startOfMonth()))
                <div class="month-prompt" role="note">
                    <span>{{ today()->format('F Y') }} has started. Switch to {{ today()->format('F') }}?</span>
                    <a class="btn btn-sm" href="{{ request()->fullUrlWithQuery(['period' => today()->format('Y-m'), 'page' => null, 'range' => null, 'from' => null, 'to' => null]) }}">Switch</a>
                </div>
            @endif
            <x-flash />
            {{ $slot }}
        </main>
        <nav aria-label="Quick navigation" class="phone-tabs no-print" data-swap="phone-tabs">
            @foreach (collect($navGroups)->flatten(1)->keyBy('route')->only(['dashboard','invoices.index','ledger.index','customers.index']) as $item)
                <a href="{{ $item['url'] }}" @if ($item['active'] || ($item['route'] === 'invoices.index' && request()->routeIs('invoices.*')) || ($item['route'] === 'ledger.index' && request()->routeIs('ledger.*','suppliers.*'))) aria-current="page" @endif>
                    <x-icon :name="$item['icon']" :size="19" />
                    {{ $item['route'] === 'ledger.index' ? 'Ledger' : $item['label'] }}
                </a>
            @endforeach
            <button type="button" data-sidebar-open aria-controls="sidebar" aria-expanded="false"><span aria-hidden="true">•••</span>More</button>
        </nav>
    </div>
</div>

@canany(['customers.view', 'invoices.view', 'products.view', 'stock.view'])
    <dialog class="portal-find" aria-labelledby="find-label" data-url="{{ route('portal.find') }}">
        <div class="flex items-center gap-2">
            <label class="sr-only" id="find-label" for="find-input">Search portal</label>
            <input type="search" id="find-input" maxlength="100" class="field" placeholder="Name, product code or invoice number" autocomplete="off" autofocus>
            <button class="icon-btn" type="button" aria-label="Close search">×</button>
        </div>
        <p role="status" class="text-sm text-muted">Enter at least two characters.</p>
        <div data-found></div>
    </dialog>
@endcanany

{{-- Drawer: add and edit forms open here, from the right, without leaving the page (like Upwork) --}}
<div id="drawer" class="drawer" hidden>
    <div class="drawer-backdrop" data-drawer-close></div>
    <section class="drawer-panel" role="dialog" aria-modal="true" aria-labelledby="drawer-title">
        <header class="flex items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-8">
            <h2 id="drawer-title" class="m-0 text-[19px] font-extrabold tracking-[-0.01em]"></h2>
            <button type="button" class="icon-btn" data-drawer-close aria-label="Close">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        </header>
        <div id="drawer-body" class="drawer-body flex flex-1 flex-col gap-4 overflow-y-auto p-5 sm:px-8 sm:py-6"></div>
    </section>
</div>

{{-- Placeholder rows shown in the drawer while its form loads --}}
<template id="drawer-skeleton">
    <span class="sr-only" role="status">Loading the form…</span>
    <div class="flex flex-col gap-5" aria-hidden="true">
        @foreach ([['w-16', 'w-full'], ['w-24', 'w-full'], ['w-20', 'w-2/3'], ['w-28', 'w-full']] as [$label, $field])
            <div class="flex flex-col gap-2"><span class="skeleton h-3 {{ $label }}"></span><span class="skeleton h-11 {{ $field }}"></span></div>
        @endforeach
        <span class="skeleton mt-1 h-11 w-32"></span>
    </div>
</template>

{{-- Confirm popup for destructive actions (filled in by app.js from the form's data-confirm text) --}}
<dialog id="confirm-dialog" class="confirm" aria-labelledby="confirm-title" aria-describedby="confirm-body">
    <div class="flex flex-col gap-5 p-6">
        <div class="flex items-start gap-3.5">
            <span class="flex size-10 flex-none items-center justify-center rounded-full bg-bad-soft text-bad" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5 2.8 19.5h18.4L12 3.5Z"/><path d="M12 10v4M12 17v.01"/></svg>
            </span>
            <div class="flex min-w-0 flex-col gap-1.5 pt-1">
                <h2 id="confirm-title" class="m-0 text-[17px] font-extrabold tracking-[-0.01em]" data-confirm-title></h2>
                <p id="confirm-body" class="m-0 text-muted [overflow-wrap:anywhere]" data-confirm-body></p>
            </div>
        </div>
        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <button type="button" class="btn" data-confirm-cancel>Keep it</button>
            <button type="button" class="btn btn-danger" data-confirm-ok>Confirm</button>
        </div>
    </div>
</dialog>

<div id="toasts" class="toasts" aria-live="polite"></div>
@if (request()->boolean('print'))
    {{-- Opened from a Print button: start printing once the page has drawn. --}}
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
@endif
</body>
</html>
