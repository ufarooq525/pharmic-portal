<div class="dash-grid">
    {{-- Month-end checklist --}}
    <section class="card span-12" aria-labelledby="close-h">
        <x-card-head id="close-h" title="Month-end checklist" icon="checklist" tone="c6">
            <span class="text-sm font-semibold">{{ $confirmed }} of {{ $files }} files confirmed</span>

        </x-card-head>
            @if ($passing)
                <ul class="m-0 flex list-none flex-col gap-2 p-0 {{ $actions ? 'border-t border-hair pt-3.5' : '' }}" aria-label="Done">
                    @foreach ($passing as $ok)
                        <li class="flex items-center gap-2.5 text-[13px] text-muted">
                            <span class="flex size-5 flex-none items-center justify-center rounded-full bg-ok-soft text-ok"><x-icon name="check" :size="13" /></span>{{ $ok }}
                        </li>
                    @endforeach
                </ul>
            @endif
        <div id="month-lock" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl px-3.5 py-3 {{ $closedMonth ? 'bg-ok-soft text-ok' : 'bg-sunk' }}">
            <span class="flex min-w-0 flex-col">
                @if ($closedMonth)
                    <b>{{ $period->format('F Y') }} is closed</b>
                    <span class="text-[12px]">By {{ $closedMonth->closedBy?->name ?? 'someone no longer here' }} on {{ $closedMonth->closed_at->format('j M Y, g:i a') }}{{ $closedMonth->note ? ' · '.$closedMonth->note : '' }}. Its figures and payroll are locked.</span>
                @else
                    <b>{{ $period->format('F Y') }} is open</b>
                    <span class="text-[12px] text-muted">Close it once every file is confirmed and invoices, payments and payroll are done. Nothing in a closed month can change until it is reopened.</span>
                @endif
            </span>
            @if ($canClose)
                @if ($closedMonth)
                    <a href="#reopen-form" data-drawer="#reopen-form" class="btn btn-sm">Reopen</a>
                @else
                    <a href="#close-form" data-drawer="#close-form" class="btn btn-primary btn-sm">Close {{ $period->format('F') }}</a>
                @endif
            @endif
        </div>
        @if ($canClose)
            @if ($closedMonth)
                <section id="reopen-form" class="card" aria-labelledby="reopen-h" data-drawer-source>
                    <h2 id="reopen-h" class="card-title">Reopen {{ $period->format('F Y') }}</h2>
                    <p class="m-0 text-muted">Imports, stock, invoices, payments and payroll for {{ $period->format('F Y') }} can be changed again, and payroll is worked out live until the month is closed again.</p>
                    <form method="post" action="{{ route('months.reopen', $period->format('Y-m')) }}" class="grid gap-4">
                        @csrf
                        <div class="flex flex-col gap-1.5">
                            <label for="reopen-reason" class="label">Why it is being reopened</label>
                            <input id="reopen-reason" name="reason" required maxlength="255" class="field" placeholder="e.g. Hamdan sent a corrected file">
                        </div>
                        <div class="flex gap-2"><button class="btn btn-primary" data-busy-label="Reopening…">Reopen month</button><button type="button" class="btn" data-drawer-close>Keep it closed</button></div>
                    </form>
                </section>
            @else
                <section id="close-form" class="card" aria-labelledby="closem-h" data-drawer-source>
                    <h2 id="closem-h" class="card-title">Close {{ $period->format('F Y') }}</h2>
                    <p class="m-0 text-muted">Once closed, nobody can confirm, revert or correct its files, post or revert stock received in it, issue or cancel its invoices, record or remove its payments, adjust its payroll or change rates starting in it. Payroll is kept exactly as it stands now.</p>
                            <p class="m-0 text-muted">Closing locks {{ $period->format('F') }}: {{ fmt_num($locks['invoices'] ?? 0) }} {{ str('invoice')->plural($locks['invoices'] ?? 0) }} and credit notes, {{ fmt_num($locks['payments'] ?? 0) }} {{ str('payment')->plural($locks['payments'] ?? 0) }} and claims, and payroll for {{ fmt_num($locks['payroll'] ?? 0) }} medical reps, kept exactly as it stands now. Files, stock received and rates starting in {{ $period->format('F') }} lock too. Reopening needs a reason.</p>
                    @if ($open > 0)
                        <p class="m-0 rounded-[12px] bg-warn-soft px-3.5 py-2.5 text-[13px] text-warn" role="note">{{ $open }} of {{ $files }} {{ str('distributor')->plural($files) }} still need attention. Their files can’t be confirmed after closing until the month is reopened.</p>
                    @endif
                    <form method="post" action="{{ route('months.close', $period->format('Y-m')) }}" class="grid gap-4">
                        @csrf
                        <div class="flex flex-col gap-1.5">
                            <label for="close-note" class="label">Note (optional)</label>
                            <input id="close-note" name="note" maxlength="255" class="field" placeholder="e.g. Checked with the accountant">
                        </div>
                        <div class="flex gap-2"><button class="btn btn-primary" data-busy-label="Closing…">Close month</button><button type="button" class="btn" data-drawer-close>Not yet</button></div>
                    </form>
                </section>
            @endif
        @endif
        <details class="fold">
            <summary>Check each distributor's file</summary>
            <div class="table-wrap">
            <table class="data">
                <thead><tr><th scope="col">Distributor</th><th scope="col" class="max-sm:hidden">City</th><th scope="col">Status</th></tr></thead>
                <tbody>
                @foreach ($checklist as $row)
                    <tr>
                        <td class="font-bold">
                            @can('imports.view')
                            <a href="{{ $row['import_id'] ? route('imports.show', $row['import_id']) : route('imports.index', $q + ['distributor' => $row['distributor_id']]) }}" class="text-ink no-underline hover:underline" data-row-target>{{ $row['name'] }}</a>
                            @else
                                {{ $row['name'] }}
                            @endcan
                        </td>
                        <td class="text-muted max-sm:hidden">{{ $row['city'] }}</td>
                        <td class="whitespace-nowrap"><x-chip :tone="$row['tone']">{{ $row['label'] }}</x-chip></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </details>
    </section>
</div>
