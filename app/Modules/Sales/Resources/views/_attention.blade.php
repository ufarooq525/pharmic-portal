<li class="attn">
    <span class="attn-icon bg-{{ $a['tone'] }}-soft text-{{ $a['tone'] }}"><x-icon :name="$icon[$a['tone']] ?? 'alert'" /></span>
    <span class="flex min-w-0 flex-1 flex-col">
        <b class="sm:truncate">{{ $a['what'] }}</b>
        <span class="text-[13px] text-muted">{{ $a['detail'] }}</span>
    </span>
    @php
        $target = match ($a['cta']) {
            'Inventory' => 'stock.view',
            'Assign' => 'customers.view',
            'Invoices' => 'invoices.view',
            'Medical reps' => 'reps.view',
            default => 'imports.view',
        };
        $label = match ($a['cta']) {
            'Assign' => $user->can('customers.assign') ? 'Assign reps' : 'View customers',
            'Upload' => $canUpload ? 'Upload' : 'View files',
            'Review import' => 'Review file',
            default => $a['cta'],
        };
    @endphp
    @can($target)
        <a href="{{ $a['url'] }}" class="btn btn-sm flex-none">{{ $label }}</a>
    @endcan
</li>
