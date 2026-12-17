@if (($row = $r->first(fn ($x) => $x['rep']->id === $editing)) && !$row['locked'])
    <section id="adjust" class="card" data-drawer-source>
        <h2 class="card-title">Adjust pay · {{ $row['profile']['name'] }}</h2>
        <form method="post" action="{{ route('payroll.adjust', $row['rep']) }}" class="grid gap-4">
            @csrf
            @method('put')
            <input type="hidden" name="period" value="{{ $current }}">
            <div class="rounded-xl border border-line p-3">
                <b>{{ $period->format('F Y') }}</b>
                <div>Gross {{ fmt_rs($row['base'],2) }} · Incentive {{ fmt_rs($row['incentive'],2) }}</div>
            </div>
            @foreach ([
                'Additions' => ['allowance'=>'Allowance','expenses'=>'Expenses','mobile'=>'Mobile','miscellaneous'=>'Miscellaneous'],
                'Deductions' => ['deductions'=>'Other deductions','recovery'=>'Advance recovery'],
                'Provident fund' => ['employee_pf'=>'Employee PF','company_pf'=>'Company PF'],
            ] as $group => $fields)
                <fieldset class="grid min-w-0 grid-cols-2 gap-3">
                    <legend class="mb-2 font-bold">{{ $group }} (Rs)</legend>
                    @foreach ($fields as $field => $label)
                        <label class="label min-w-0">{{ $label }}
                            <input name="{{ $field }}" type="number" min="0" step="0.01" max="{{ $field === 'recovery' ? $recoverable : 10000000 }}" value="{{ old($field,$row[$field]) }}" class="field num mt-1">
                        </label>
                    @endforeach
                    @if (isset($fields['recovery']))
                        <small class="col-span-full text-muted">Available to recover this month {{ fmt_rs($recoverable,2) }}</small>
                    @elseif (isset($fields['company_pf']))
                        <small class="col-span-full text-muted">Enter each contribution separately. Use 0 for none. Only employee PF reduces net pay.</small>
                    @endif
                </fieldset>
            @endforeach
            <label class="label">Note on payslip
                <input name="note" maxlength="255" value="{{ old('note',$row['note']) }}" class="field mt-1">
            </label>
            <div class="flex gap-2">
                <button class="btn btn-primary">Save pay</button>
                <button type="button" class="btn" data-drawer-close>Cancel</button>
            </div>
        </form>
    </section>
@endif

@if ($row = $r->first(fn ($x) => $x['rep']->id === $paying))
    <section id="record-pay" class="card" data-drawer-source>
        <h2 class="card-title">{{ $advance ? 'Record advance' : 'Record salary payment' }}</h2>
        <form method="post" action="{{ route('payroll.record',$row['rep']) }}" class="grid gap-4">
            @csrf
            <input type="hidden" name="token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="period" value="{{ $current }}">
            <input type="hidden" name="kind" value="{{ $advance ? 'advance' : 'salary' }}">
            <div class="rounded-xl border border-line p-4">
                <b>{{ $row['profile']['name'] }} · {{ $period->format('F Y') }}</b>
                @if ($advance)
                    <p class="mb-0">Choose the month the advance was paid. Recover it later in Adjust pay.</p>
                @else
                    <input type="hidden" name="expected_due" value="{{ $row['due'] }}">
                    <div class="text-muted">Net pay {{ fmt_rs($row['net'],2) }} · Paid {{ fmt_rs($row['paid'],2) }}</div>
                    <div class="mt-2 text-lg font-bold">Due {{ fmt_rs($row['due'],2) }}</div>
                    @unless ($row['locked'])
                        <p class="mb-0 text-warn">The first payment locks this slip, including incentives and PF.</p>
                        @if (is_null($row['employee_pf']) || is_null($row['company_pf']))
                            <p class="mb-0">PF is incomplete. Check both amounts in Adjust pay before recording.</p>
                        @endif
                    @endunless
                @endif
            </div>
            <label class="label">Amount paid, Rs
                <input required name="amount" type="number" min="0.01" step="0.01" @unless ($advance) max="{{ $row['due'] }}" @endunless value="{{ old('amount', $advance ? '' : $row['due']) }}" class="field num mt-1">
            </label>
            <div>
                <label for="paid-on" class="label">Payment date</label>
                <input required id="paid-on" name="paid_on" type="date" value="{{ old('paid_on', $advance && !$period->isCurrentMonth() ? '' : today()->toDateString()) }}" @if ($advance) min="{{ $period->toDateString() }}" @endif max="{{ $advance && $period->lt(today()->startOfMonth()) ? $period->endOfMonth()->toDateString() : today()->toDateString() }}" class="field mt-1">
            </div>
            <label class="label">Method
                <select name="method" class="field mt-1">
                    @foreach (['cash','bank','cheque','mobile'] as $method)
                        <option value="{{ $method }}" @selected(old('method') === $method)>{{ ucfirst($method) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="label">Reference (optional)
                <input name="reference" maxlength="120" value="{{ old('reference') }}" class="field mt-1">
            </label>
            <div class="flex flex-wrap gap-2">
                <button class="btn btn-primary">{{ $advance ? 'Record advance' : 'Record payment' }}</button>
                <button type="button" class="btn" data-drawer-close>Cancel</button>
            </div>
        </form>
    </section>
@endif
