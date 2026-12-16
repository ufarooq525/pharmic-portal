@props(['id', 'value', 'placeholder'])
<div class="list-search">
    <input id="{{ $id }}" name="q" type="search" value="{{ $value }}" placeholder="{{ $placeholder }}" maxlength="100" class="field">
    <button type="button" aria-label="Clear search" data-reset-search>×</button>
</div>
