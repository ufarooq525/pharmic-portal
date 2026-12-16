@props(['url', 'name', 'active', 'effect', 'restoreEffect' => ''])
@php
    $action = $active ? 'Mark inactive' : 'Restore';
    $label = $active ? 'Delete '.$name.' (mark inactive)' : 'Restore '.$name;
    $question = $active ? 'Mark '.$name.' inactive? '.$effect : 'Restore '.$name.'? '.$restoreEffect;
@endphp
<form method="post" action="{{ $url }}" data-ajax data-confirm="{{ trim($question) }}" class="no-print inline-flex">
    @csrf
    @method('PATCH')
    <input type="hidden" name="active" value="{{ $active ? 0 : 1 }}">
    <button type="submit" class="btn btn-sm row-icon {{ $active ? 'is-delete' : 'is-restore' }}" title="{{ $label }}" aria-label="{{ $label }}">
        <x-icon :name="$active ? 'trash' : 'restore'" :size="17" />
        <span class="sr-only">{{ $action }}</span>
    </button>
</form>
