@php
    $groupIcons = [
        'Overview' => 'home', 'Sales' => 'trend', 'Accounts & ledgers' => 'book', 'Inventory' => 'box',
        'People' => 'people', 'Finance' => 'wallet', 'Reports' => 'chart', 'Administration' => 'shield',
    ];
    $keywords = [
        'ledger.index' => 'customers payments claims statements', 'ledger.direct' => 'mr receipts collections',
        'ledger.cash' => 'challan cash collected', 'adjust' => 'adjustments corrections count',
        'payroll.index' => 'salary payslips payments', 'payroll.packs' => 'preview bonus',
        'invoices.index' => 'billing credit notes', 'returns' => 'returns', 'imports.index' => 'uploads',
        'products.index' => 'catalog rates', 'salesmen' => 'salesman', 'workspace.close' => 'month end',
    ];
@endphp
<nav aria-label="Pages" class="sb-pages" data-menu-user="{{ $user->id }}">
    @if (collect($navGroups)->sum(fn ($items) => count($items)) > 1)
        <div class="sb-search sb-label">
            <x-icon name="search" :size="17" />
            <input type="search" aria-label="Search menu" placeholder="Search menu" autocomplete="off" data-menu-search>
        </div>
        <button class="icon-btn sb-only" type="button" data-menu-expand aria-label="Expand and search menu" title="Search menu">
            <x-icon name="search" />
        </button>
    @endif
    <div class="sb-scroll" data-menu-scroll>
        @foreach ($navGroups as $group => $items)
            <div class="sb-section" data-section="{{ $group }}">
                @if ($group)
                    <button type="button" class="sb-heading sb-label" aria-expanded="true" aria-controls="menu-{{ $loop->index }}">
                        <x-icon :name="$groupIcons[$group]" :size="18" />
                        <span>{{ $group }}</span>
                        @if ($pendingCount = collect($items)->sum('badge'))
                            <span class="side-badge" aria-label="{{ $pendingCount }} pending files">{{ $pendingCount }}</span>
                        @endif
                        <x-icon name="chevron" class="sb-arrow" :size="15" />
                    </button>
                @endif
                <div class="sb-links" id="menu-{{ $loop->index }}">
                    @foreach ($items as $item)
                        <a class="side-link" href="{{ $item['url'] }}" title="{{ $item['label'] }}" aria-label="{{ $item['label'] }}"
                           data-page="{{ $item['route'] }}" data-keywords="{{ $keywords[$item['route']] ?? '' }}"
                           @if ($item['active']) aria-current="page" @endif
                           @if ($item['route'] === 'offline.work') data-no-soft @endif
                           @if ($item['route'] === 'receive') data-drawer="#receive" data-drawer-title="Receive stock" @endif>
                            <x-icon :name="$item['icon']" :size="18" />
                            <span class="sb-label flex-1">{{ $item['label'] }}</span>
                            @if ($item['badge'])
                                <span class="side-badge">{{ $item['badge'] }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach
        <p class="sb-empty" role="status" hidden>No matching pages. Try another name.</p>
    </div>
</nav>
