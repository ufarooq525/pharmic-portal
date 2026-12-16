@props(['id', 'name', 'label', 'period'])
@php($date = old($name, now()->toDateString()))
<div class="flex min-w-0 flex-col gap-1.5">
    <label for="{{ $id }}" class="label">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" type="date" required max="{{ now()->toDateString() }}"
           value="{{ $date }}" class="field" data-working-month="{{ $period->format('Y-m') }}">
    <span role="status" class="text-xs font-semibold text-warn" @if (str_starts_with((string) $date, $period->format('Y-m'))) hidden @endif>
        This date falls outside {{ $period->format('F Y') }}. The entry will go into the month of the date above.
    </span>
</div>
