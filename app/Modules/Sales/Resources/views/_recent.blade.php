<div class="recent-bills">
    @forelse ($recent as $inv)
        <a class="bill-row" href="{{ route('invoices.index', $q + ['search' => $inv->number]) }}">
            <span class="bill-avatar">{{ $initials($inv->billTo()) }}</span>
            <span class="bill-name"><b>{{ $inv->billTo() }}</b><small>{{ $inv->number }} · {{ $inv->issued_on?->format('d-m-Y') }}</small><small>Created {{ fmt_timestamp($inv->created_at) }}</small></span>
            <strong>{{ fmt_rs($inv->total) }}</strong>
            <x-chip :tone="$inv->status->value === 'cancelled' ? 'mute' : $inv->kind->tone()">{{ $inv->status->value === 'cancelled' ? 'Cancelled' : $inv->kind->label() }}</x-chip>
        </a>
    @empty
        <p class="text-sm text-muted">No invoices for {{ $period->format('F Y') }} yet.</p>
    @endforelse
</div>
