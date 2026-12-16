@props(['label' => 'Print / PDF'])
{{-- Opens this page with every row on one page in a new tab and starts printing; "Save as PDF" in the print dialog makes a PDF. --}}
<a href="{{ request()->fullUrlWithQuery(['print' => 1]) }}" target="_blank" rel="noopener" {{ $attributes->merge(['class' => 'btn']) }}><x-icon name="printer" :size="16" /> {{ $label }}</a>
