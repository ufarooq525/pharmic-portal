@props(['export' => null, 'exportLabel' => 'Export to Excel', 'printLabel' => 'Print / PDF'])
{{--
    One Print / Export menu, in the same place and order on every page: Print first, then the Excel
    exports. Extra items (e.g. a second export) go in the slot as <a class="menu-item">.
--}}
<details class="menu relative" {{ $attributes }}>
    <summary class="btn list-none"><x-icon name="printer" :size="16" /> Print / Export <span aria-hidden="true">▾</span></summary>
    <div class="menu-list absolute right-0 z-30 mt-1.5 flex min-w-[220px] flex-col gap-0.5 rounded-2xl border border-line bg-surface p-1.5 shadow-lg" role="menu">
        <a href="{{ request()->fullUrlWithQuery(['print' => 1]) }}" target="_blank" rel="noopener" class="menu-item" role="menuitem"><x-icon name="printer" :size="15" /> {{ $printLabel }}</a>
        @if ($export)
            <x-pdf-actions :url="$export" menu />
            <a href="{{ $export }}" class="menu-item" role="menuitem"><x-icon name="download" :size="15" /> {{ $exportLabel }}</a>
        @endif
        {{ $slot }}
    </div>
</details>
