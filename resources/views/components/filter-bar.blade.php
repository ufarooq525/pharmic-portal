@props(['filters' => [], 'options' => [], 'keep' => []])
{{--
    The one filter bar (Distributor, Product, Medical rep): same place and order on every page that has
    it, values kept when switching tabs, and each active filter shown as a chip that removes it.
    $options: name => [label, list of {id, name}]. $keep: extra query values the form must carry (view, status…).
--}}
@php
    $active = collect($options)->filter(fn ($o, $name) => filled($filters[$name] ?? null))
        ->map(fn ($o, $name) => [$o[0], collect($o[1])->firstWhere('id', $filters[$name])?->name]);
@endphp
{{-- One row: active filters as chips, then the filters, which stay put (right-aligned) when a chip appears.
     Nothing goes on a second line, so picking a filter never moves the table below. --}}
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-end justify-end gap-2']) }}>
    @if ($active->isNotEmpty())
        <div class="flex min-h-10 flex-wrap items-center gap-1.5 text-[13px]" aria-label="Active filters">
            @foreach ($active as $name => [$label, $value])
                <a href="{{ request()->fullUrlWithQuery([$name => null, 'page' => null]) }}" class="chip bg-soft text-softfg" aria-label="Remove filter {{ $label }}: {{ $value }}">{{ $label }}: {{ $value }} <span aria-hidden="true">×</span></a>
            @endforeach
            @if ($active->count() > 1)
                <a href="{{ request()->fullUrlWithQuery(array_fill_keys($active->keys()->all(), null) + ['page' => null]) }}" class="text-[13px]">Clear all</a>
            @endif
        </div>
    @endif
    <form method="get" class="flex flex-wrap items-end gap-2" aria-label="Filters">
        <x-keep-page-size />
        @foreach ($keep as $k => $v)
            @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
        @foreach ($options as $name => [$label, $list])
            <div class="flex flex-col gap-1">
                <label for="f-{{ $name }}" class="label">{{ $label }}</label>
                <select id="f-{{ $name }}" name="{{ $name }}" class="field min-h-10 w-auto py-1.5" data-autosubmit>
                    <option value="">All</option>
                    @foreach ($list as $o)
                        <option value="{{ $o->id }}" @selected(($filters[$name] ?? null) === $o->id)>{{ $o->name }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <noscript><button class="btn btn-sm">Apply</button></noscript>
    </form>
</div>
