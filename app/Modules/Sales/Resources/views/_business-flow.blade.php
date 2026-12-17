@php
    $steps = [
        ['warehouse', 'Receive stock', 'Enter the delivery and purchase cost. Company stock increases.', 'stock.view', 'inventory.index'],
        ['receipt', 'Issue an invoice', 'Sell to a direct customer or distributor. Stock leaves once and the buyer owes us.', 'invoices.view', 'invoices.index'],
        ['wallet', 'Collect payment', 'Record who collected it and apply it to the account. Claims reduce balances separately.', 'ledger.view', 'ledger.index'],
        ['upload', 'Confirm customer files', 'The portal deducts 10% from reported sales. Resales never deduct company stock or add turnover.', 'imports.view', 'imports.index'],
        ['people', 'Review rep sales', 'Credit the rep for each customer and product. Check unassigned sales before reviewing incentives.', 'dashboard.view', 'reports.performance'],
        ['checklist', 'Check the month', 'Review files, unpaid accounts and payroll before closing the working month.', 'dashboard.view', 'workspace.close'],
    ];
@endphp
<div class="biz-flow">
    @foreach ($steps as [$symbol, $title, $note, $permission, $destination])
        @if ($loop->first || $loop->index===3)
            <h3>{{ $loop->first ? 'Company sales and cash' : 'Distributor files and monthly review' }}</h3>
        @endif
        <article>
            <i><x-icon :name="$symbol" /></i>
            <b>
                @can ($permission)
                    <a href="{{ route($destination, $destination === 'reports.performance' ? $repQuery : $q) }}">{{ $title }} <x-icon name="arrow" :size="14" /></a>
                @else
                    {{ $title }}
                @endcan
            </b>
            <p>{{ $note }}</p>
        </article>
    @endforeach
    @can('customers.view')
        <footer class="no-print">
            <a class="workspace-link" href="{{ route('customers.direct.index', $q) }}">Direct customers</a>
            <a class="workspace-link" href="{{ route('customers.distributor.index', $q) }}">Distributor customers</a>
        </footer>
    @endcan
</div>
