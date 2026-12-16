@php
    // An icon per kind of action, read from its wording.
    $iconFor = fn (string $action) => match (true) {
        str_contains($action, 'Upload'), str_contains($action, 'Attached') => 'upload',
        str_contains($action, 'Confirm') => 'check',
        str_contains($action, 'payment'), str_contains($action, 'Payment') => 'cash',
        str_contains($action, 'Linked'), str_contains($action, 'Unlinked') => 'link',
        str_contains($action, 'stock'), str_contains($action, 'Stock') => 'box',
        str_contains($action, 'rep'), str_contains($action, 'Rep') => 'user-check',
        str_contains($action, 'invoice'), str_contains($action, 'Invoice') => 'receipt',
        str_contains($action, 'Revert'), str_contains($action, 'Discard'), str_contains($action, 'Removed') => 'refresh',
        str_contains($action, 'rate'), str_contains($action, 'Rate'), str_contains($action, 'Correct'), str_contains($action, 'Edited') => 'pencil',
        default => 'clock',
    };
    $dayLabel = fn ($d) => $d->isToday() ? 'Today' : ($d->isYesterday() ? 'Yesterday' : $d->format('l, j M Y'));
    $filtered = $action || $person || $from || $to;
@endphp
<x-layouts.app title="Activity log" description="Who did what and when in the portal.">
    <x-page-header title="Activity log" sub="Who did what and when. Entries cannot be edited or deleted." />

    <section class="card" aria-labelledby="act-h">
        <h2 id="act-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c7)"><x-icon name="clock" /></span>Recent activity</h2>

        <form method="get" class="activity-filters" aria-label="Filter the activity log">
            <x-keep-page-size />
            <div class="flex min-w-0 flex-col gap-1 max-sm:w-full">
                <label for="act-filter" class="label">Action</label>
                <select id="act-filter" name="action" class="field min-h-10 w-full py-1.5 max-sm:w-full" data-autosubmit>
                    <option value="">All actions</option>
                    @foreach ($actions as $a)
                        <option value="{{ $a }}" @selected($a === $action)>{{ $a }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex min-w-0 flex-col gap-1 max-sm:w-full">
                <label for="act-user" class="label">Person</label>
                <select id="act-user" name="user" class="field min-h-10 w-full py-1.5 max-sm:w-full" data-autosubmit>
                    <option value="">Everyone</option>
                    @foreach ($people as $id => $name)
                        <option value="{{ $id }}" @selected($person === $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex flex-col gap-1">
                <label for="act-from" class="label">From</label>
                <input id="act-from" name="from" type="date" value="{{ $from }}" class="field min-h-10 w-full py-1.5" data-autosubmit>
            </div>
            <div class="flex flex-col gap-1">
                <label for="act-to" class="label">To</label>
                <input id="act-to" name="to" type="date" value="{{ $to }}" class="field min-h-10 w-full py-1.5" data-autosubmit>
            </div>
            <div @unless ($filtered) inert class="invisible" @endunless><a href="{{ route('activity.index') }}" class="btn btn-sm mb-0.5">Clear filters</a></div>
            <noscript><button class="btn">Filter</button></noscript>
        </form>

        @if ($logs->isNotEmpty())
            <div class="table-wrap">
                <table class="data" data-cards="1 2 3">
                    <thead><tr><th scope="col">Time</th><th scope="col">Person</th><th scope="col">Action</th><th scope="col">Detail</th></tr></thead>
                    <tbody>
                    @foreach ($logs as $log)
                        {{-- A heading row each time the day changes --}}
                        @if ($loop->first || ! $log->created_at->isSameDay($logs[$loop->index - 1]->created_at))
                            <tr class="day-row"><th scope="rowgroup" colspan="4">{{ $dayLabel($log->created_at) }}</th></tr>
                        @endif
                        <tr>
                            <td class="whitespace-nowrap text-muted tabular-nums">{{ $log->created_at->format('H:i') }}</td>
                            <td class="whitespace-nowrap">{{ $log->user?->name ?? 'System' }}</td>
                            <td class="whitespace-nowrap">
                                <span class="inline-flex items-center gap-2 font-semibold">
                                    <span class="flex size-7 flex-none items-center justify-center rounded-lg bg-sunk text-muted"><x-icon :name="$iconFor($log->action)" :size="15" /></span>{{ $log->action }}
                                </span>
                            </td>
                            <td class="min-w-[280px] text-[13.5px]">
                                {{-- Long details fold to one line; "more" opens the rest --}}
                                @if (mb_strlen((string) $log->detail) > 140)
                                    <details class="activity-detail">
                                        <summary>{{ mb_substr($log->detail, 0, 130) }}… <span class="link-btn px-1">more</span></summary>
                                        <p class="m-0 mt-1">{{ $log->detail }}</p>
                                    </details>
                                @else
                                    {{ $log->detail }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $logs->links() }}
        @else
            <x-empty>{{ $filtered ? 'Nothing matches these filters.' : 'Nothing recorded yet. Uploads, confirmations, rate changes, payments and stock receipts appear here.' }}</x-empty>
        @endif
    </section>
</x-layouts.app>
