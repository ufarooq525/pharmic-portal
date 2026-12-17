@props(['filters' => [], 'options' => [], 'keep' => [], 'showScope' => true])
{{--
    The one filter bar (Distributor, Product, Medical rep): same place and order on every page that has
    it, values kept when switching tabs, and each active filter shown as a chip that removes it.
    $options: name => [label, list of {id, name}]. $keep: extra query values the form must carry (view, status…).
--}}
@php
    $active = collect($options)->filter(fn ($o, $name) => filled($filters[$name] ?? null))
        ->map(fn ($o, $name) => [$o[0], collect($o[1])->firstWhere('id', $filters[$name])?->name]);
@endphp
<div {{ $attributes->merge(['class' => 'list-filters']) }}>
    <form method="get" aria-label="Filters">
        <x-keep-page-size />
        @foreach ($keep as $k => $v)
            @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
        @if ($showScope && ! isset($options['account']) && ! isset($options['distributor']) && isset($options['product']))
            <div class="min-w-0">
                <div class="filter-label"><span class="label">{{ request()->routeIs('reports.*') ? 'Customer' : 'Distributor' }}</span></div>
                <span class="field block min-h-10 py-1.5 text-muted">{{ request()->routeIs('reports.*') ? 'All stock' : 'Direct customers' }}</span>
            </div>
        @endif
        @foreach ($options as $name => [$label, $list])
            <div class="min-w-0">
                <div class="filter-label">
                    <label for="f-{{ $name }}" class="label">{{ $label }}</label>
                    @if (isset($active[$name]))
                        <a href="{{ request()->fullUrlWithQuery([$name => $name === 'distributor' ? 0 : null, 'page' => null]) }}" aria-label="Remove filter {{ $label }}: {{ $active[$name][1] }}">×</a>
                    @endif
                    @if ($loop->last && $active->count() > 1)
                        <a class="ml-auto text-xs" href="{{ request()->fullUrlWithQuery($active->mapWithKeys(fn ($item, $key) => [$key => $key === 'distributor' ? 0 : null])->all() + ['page' => null]) }}">Clear all</a>
                    @endif
                </div>
                <select id="f-{{ $name }}" name="{{ $name }}" class="field min-h-10 py-1.5" data-autosubmit>
                    <option value="">All</option>
                    @foreach ($list as $o)
                        <option value="{{ $o->id }}" @selected((string) ($filters[$name] ?? '') === (string) $o->id)>{{ $o->name }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <noscript><button class="btn btn-sm">Apply</button></noscript>
    </form>
</div>
