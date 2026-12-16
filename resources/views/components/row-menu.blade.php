@props(['id', 'label'])
<button type="button" class="btn btn-sm" popovertarget="{{ $id }}" aria-label="{{ $label }}">⋯</button>
<div id="{{ $id }}" popover class="row-menu">{{ $slot }}</div>
