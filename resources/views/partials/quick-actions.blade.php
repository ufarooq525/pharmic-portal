@php
    $monthQuery = ['period' => $period->format('Y-m')];
    $billing = $user->can('invoices.view') && $user->can('invoices.issue');
    $shortcuts = array_filter([
        $billing ? ['receipt', 'New invoice', route('invoices.index', $monthQuery + ['new' => 1]), 'bill' => 'invoice'] : null,
        $billing ? ['box', 'Return goods', route('invoices.index', $monthQuery + ['kind' => 'return']), 'bill' => 'return'] : null,
        $user->can('ledger.view') && $user->can('ledger.record') ? ['wallet', 'Choose account for payment', route('ledger.index', $monthQuery)] : null,
        $user->can('stock.view') && $user->can('stock.receive') ? ['warehouse', 'Receive stock', route('inventory.index', $monthQuery).'#receive', '#receive'] : null,
        $user->can('imports.view') && $user->can('imports.upload') ? ['upload', 'Upload distributor file', route('imports.index', $monthQuery)] : null,
    ]);
@endphp
<div data-swap="quick-actions" class="empty:hidden">@if ($shortcuts)
    <details class="quick-menu">
        <summary class="btn btn-primary" aria-label="New entry"><x-icon name="plus" :size="17" /> <span class="max-sm:sr-only">New</span></summary>
        <div class="card">
            @foreach ($shortcuts as $shortcut)
                <a href="{{ $shortcut[2] }}" @isset($shortcut[3]) data-drawer="{{ $shortcut[3] }}" @endisset
                   @isset($shortcut['bill']) data-start-bill="{{ $shortcut['bill'] }}" @endisset>
                    <x-icon :name="$shortcut[0]" :size="18" />{{ $shortcut[1] }}
                </a>
            @endforeach
        </div>
    </details>
@endif</div>
