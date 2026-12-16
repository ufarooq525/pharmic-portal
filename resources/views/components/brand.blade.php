@props(['compact' => false])
<span class="inline-flex items-center gap-2.5">
    <img src="{{ asset('favicon.svg') }}" alt="" width="36" height="36" @class(['shrink-0', 'size-6' => $compact])>
    <span @class(['font-extrabold tracking-[-0.04em]', 'sb-label text-[23px]' => ! $compact, 'text-base' => $compact])>{{ config('pharmic.brand') }}</span>
</span>
