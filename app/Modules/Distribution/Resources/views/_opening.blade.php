@can('months.openings')
    <fieldset class="grid min-w-0 gap-2 rounded-2xl bg-sunk p-3.5 sm:col-span-2">
        <legend class="sr-only">Opening balance</legend>
        @if (\App\Modules\Sales\Support\MonthLock::openingsLocked())
            <b>Opening balance · {{ fmt_rs(abs($opening), 2) }}{{ $opening < 0 ? ' paid in advance' : '' }}</b>
            <span class="text-sm text-muted">Opening balances are locked because a month has been closed.</span>
        @else
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="label flex flex-col gap-1.5">Opening balance (Rs)
                    <input type="number" class="field" name="opening_balance" inputmode="decimal" min="0" step="0.01" max="999999999"
                           value="{{ $opening ? number_format(abs($opening), 2, '.', '') : '' }}" placeholder="0.00">
                </label>
                <label class="label flex flex-col gap-1.5">Balance type
                    <select name="opening_direction" data-native class="field">
                        <option value="due" @selected($opening >= 0)>They owe us</option>
                        <option value="advance" @selected($opening < 0)>Paid in advance</option>
                    </select>
                </label>
            </div>
            <span class="text-[13px] text-muted">{{ $opening ? 'This changes the starting amount for every statement. Enter 0 to clear it.' : 'Leave blank if there is no starting balance.' }}</span>
        @endif
    </fieldset>
@endcan
