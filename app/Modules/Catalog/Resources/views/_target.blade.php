@if ($rate?->hasTarget())
    <b>{{ fmt_num($rate->target_packs) }} boxes</b>
    <small class="block text-muted">{{ fmt_rs($rate->target_amount, 2) }}</small>
@else
    <span class="text-muted">None</span>
@endif
