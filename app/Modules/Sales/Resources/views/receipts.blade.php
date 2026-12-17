{{-- Inventory → Stock received: every delivery posted, newest first, with revert. --}}
<x-layouts.app title="Inventory · Stock received" description="Deliveries of stock received, newest first.">
    @include('sales::_inventory-header', ['tab' => 'receipts', 'sub' => 'Every delivery of goods you have received into stock, newest first. Add one with Receive stock. A wrong one can be reverted; it stays here marked “Reverted”.'])

    <section id="receipts" class="card scroll-mt-4" aria-labelledby="rcpt-h">
        <h2 id="rcpt-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c2)"><x-icon name="truck" /></span>Stock received</h2>
        @if ($receipts->isNotEmpty())
            <div class="table-wrap">
                <table class="data" data-cards="1 2 3 4 5 6">
                    <thead><tr><th scope="col">Received</th><th scope="col">Receipt</th><th scope="col">Products</th><th scope="col" class="r">Units</th><th scope="col">Recorded by</th><th scope="col">Status</th>@if ($canRevert)<th scope="col"><span class="sr-only">Actions</span></th>@endif</tr></thead>
                    <tbody>
                    @foreach ($receipts as $rc)
                        <tr>
                            <td class="whitespace-nowrap text-muted tabular-nums">{{ $rc->received_on->format('j M Y') }}</td>
                            <td><span class="block font-semibold">#{{ $rc->id }}{{ $rc->reference ? ' · '.$rc->reference : '' }}</span><span class="text-[13px] text-muted">{{ collect([$rc->supplier, $rc->original_name, $rc->note])->filter()->join(' · ') ?: 'Entered by hand' }}</span></td>
                            <td>
                                @forelse ($rc->movements as $movement)
                                    <span class="block">{{ $movement->product?->name ?? 'Unknown product' }} <span class="text-muted">× {{ fmt_num($movement->units) }}</span>
                                    @can('stock.receive')<small class="block text-muted">{{ $movement->unit_cost === null ? 'No saved rate' : fmt_rs($movement->unit_cost,2).' per unit' }}</small>@endcan</span>
                                @empty
                                    {{ $rc->line_count }} {{ Str::plural('product', $rc->line_count) }}
                                    <span class="block text-[13px] text-muted">Product details unavailable</span>
                                @endforelse
                            </td>
                            <td class="r">{{ fmt_num($rc->total_units) }}</td>
                            <td>
                                {{ $rc->createdBy?->name }}
                                <span class="block text-[13px] text-muted">{{ $rc->original_name ? 'Uploaded' : 'Entered' }} {{ fmt_timestamp($rc->created_at) }}</span>
                            </td>
                            <td>
                                @if ($rc->isPosted())
                                    <x-chip tone="ok">Posted</x-chip>
                                    @can('stock.receive')
                                        @if($rc->supplier_account_id)
                                            <span class="block text-sm">{{ $suppliers->get($rc->supplier_account_id) }} · Linked</span>
                                        @elseif($suppliers->isNotEmpty())
                                            <details class="fold">
                                                <summary>Link supplier</summary>
                                                <form method="post" action="{{ route('suppliers.link',$rc) }}" class="grid gap-2">
                                                    @csrf
                                                    <label>Confirm the company owed for this receipt
                                                        <select name="supplier_account_id" class="field" required>
                                                            <option value="">Select supplier</option>
                                                            @foreach($suppliers as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                                                        </select>
                                                    </label>
                                                    <button class="btn">Link receipt once</button>
                                                </form>
                                            </details>
                                        @endif
                                    @endcan
                                @else
                                    <x-chip tone="mute">Reverted</x-chip>
                                    <span class="block text-[13px] text-muted">{{ fmt_timestamp($rc->reverted_at) }}</span>
                                @endif
                            </td>
                            @if ($canRevert)
                                <td class="text-right">
                                    @if ($rc->isPosted())
                                        <form method="post" action="{{ route('inventory.receipts.revert', $rc) }}" data-ajax data-confirm="Revert receipt #{{ $rc->id }}? Its {{ fmt_num($rc->total_units) }} units come back out of stock.">
                                            @csrf
                                            <button class="btn btn-sm btn-destructive" data-busy-label="Reverting…">Revert</button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $receipts->links() }}
            <p class="m-0 text-[13px] text-muted">A wrong receipt can be reverted: its units come back out of stock and the receipt stays here marked “Reverted”. Reverting is refused if that stock has already been sold.</p>
        @else
            <x-empty>No stock received yet. Opening stock came from the Excel sheet.</x-empty>
        @endif
    </section>
</x-layouts.app>
