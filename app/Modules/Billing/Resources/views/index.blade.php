@php
    $q = ['period' => $period->format('Y-m')];
    $billTo = $customer ? $customer->name.($customer->area ? ', '.$customer->area : '') : ($distributor ? $distributor->name.', '.$distributor->city : null);
    $cancelled = \App\Modules\Billing\Enums\InvoiceStatus::Cancelled;
    $isReturn = $kind === \App\Modules\Billing\Enums\InvoiceKind::ReturnInvoice;
    $docName = $kind->label();
    $docLower = mb_strtolower($docName);
@endphp
<x-layouts.app title="Invoices" description="Invoices for a distributor or a single customer from confirmed sales, with sales tax and withholding tax.">
    <x-page-header title="Invoices" sub="Bill a distributor’s whole account, or one customer. The invoice bills what was sold; the return invoice records what came back. Both fill in from confirmed sales." />

    <nav class="tabs" aria-label="Document">
        @foreach (\App\Modules\Billing\Enums\InvoiceKind::issuable() as $k)
            <a href="{{ route('invoices.index', $q + array_filter(['to' => $to, 'kind' => $k->value, 'bill' => $bill, 'of' => $of?->id])) }}" class="tab" @if ($kind === $k) aria-current="page" @endif>{{ $k->label() }}</a>
        @endforeach
    </nav>

    <form method="get" class="toolbar" aria-label="Bill to">
        <x-keep-page-size />
        <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
        <input type="hidden" name="kind" value="{{ $kind->value }}">
        <input type="hidden" name="bill" value="{{ $bill }}">
        <div class="flex flex-col gap-1.5">
            <span class="label">Bill to</span>
            <nav class="tabs p-0.5" aria-label="Bill a distributor or one customer">
                <a href="{{ route('invoices.index', $q + ['kind' => $kind->value, 'bill' => 'distributor']) }}" class="tab py-[7px]" @if ($bill === 'distributor') aria-current="page" @endif>A distributor</a>
                <a href="{{ route('invoices.index', $q + ['kind' => $kind->value, 'bill' => 'customer']) }}" class="tab py-[7px]" @if ($bill === 'customer') aria-current="page" @endif>One customer</a>
            </nav>
        </div>
        @if ($bill === 'distributor')
            <div class="flex min-w-0 flex-col gap-1.5 max-sm:w-full">
                <label for="bill-to" class="label">Distributor</label>
                <select id="bill-to" name="to" class="field w-auto min-w-0 max-sm:w-full sm:min-w-[300px]" data-autosubmit>
                    <option value="">Choose a distributor…</option>
                    @foreach ($distributors as $d)
                        <option value="d:{{ $d->id }}" @selected($to === 'd:'.$d->id)>{{ $d->name }}, {{ $d->city }}</option>
                    @endforeach
                </select>
            </div>
        @else
            <div class="flex min-w-0 flex-col gap-1.5 max-sm:w-full">
                <label for="bill-of" class="label">Customer of</label>
                <select id="bill-of" name="of" class="field w-auto min-w-0 max-sm:w-full sm:min-w-[240px]" data-autosubmit>
                    <option value="">Choose the distributor…</option>
                    @foreach ($distributors as $d)
                        <option value="{{ $d->id }}" @selected($of?->id === $d->id)>{{ $d->name }} ({{ $customers->get($d->id)?->count() ?? 0 }})</option>
                    @endforeach
                </select>
            </div>
            @if ($of)
                <div class="flex min-w-0 flex-col gap-1.5 max-sm:w-full">
                    <label for="bill-to" class="label">Customer</label>
                    <select id="bill-to" name="to" class="field w-auto min-w-0 max-sm:w-full sm:min-w-[320px]" data-autosubmit>
                        <option value="">{{ $customers->has($of->id) ? 'Choose a customer… (type to jump)' : 'No customer bought in '.$period->format('F Y') }}</option>
                        @foreach ($customers->get($of->id, collect())->sortBy('name') as $c)
                            <option value="c:{{ $c->id }}" @selected($to === 'c:'.$c->id)>{{ $c->name }}{{ $c->area ? ' · '.$c->area : '' }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        @endif
        <noscript><button class="btn">Show</button></noscript>
    </form>

    @if ($distributor)
        <section class="card gap-5" aria-labelledby="doc-h">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex flex-col gap-1">
                    <span class="label">{{ $issued ? ($issued->status === $cancelled ? 'Cancelled '.$docLower : $docName) : $docName.' · draft, not issued yet' }}</span>
                    <h2 id="doc-h" class="m-0 text-[24px] font-extrabold tracking-[-0.02em]">{{ $issued?->number ?? $kind->prefix().'-'.$period->format('ym').'-····' }}</h2>
                    <span class="text-muted">{{ config('pharmic.company') }}{{ config('pharmic.ntn') ? ' · NTN '.config('pharmic.ntn') : '' }}{{ config('pharmic.strn') ? ' · STRN '.config('pharmic.strn') : '' }}</span>
                </div>
                <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-[14px]">
                    <dt class="text-muted">Bill to</dt><dd class="m-0 font-bold">{{ $billTo }}</dd>
                    <dt class="text-muted">Account</dt><dd class="m-0">{{ $customer ? 'Customer of '.$distributor->name : 'Distributor account' }}</dd>
                    <dt class="text-muted">Period</dt><dd class="m-0">{{ $period->format('F Y') }}</dd>
                    @if ($issued)
                        <dt class="text-muted">Issued</dt><dd class="m-0">{{ $issued->issued_at->format('j M Y, g:i a') }} by {{ $issued->issuedBy?->name }}</dd>
                    @endif
                </dl>
            </div>

            @if ($lines)
                @include('billing::_lines')
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-soft px-[18px] py-3.5 text-softfg">
                    <span class="font-semibold">{{ $isReturn ? 'Goods returned by the customer, at the rate they were sold for. It reduces what is owed.' : 'Bonus units are at zero value. Returns go on the return invoice.' }} An issued {{ $docLower }} is locked; corrections go through a credit note.</span>
                    <span class="text-[22px] font-extrabold">{{ fmt_rs($totals['total']) }}</span>
                </div>

                <div class="flex flex-wrap gap-2">
                    @if (! $issued && $canIssue && ! $covered)
                        <form method="post" data-ajax action="{{ route('invoices.store') }}">
                            @csrf
                            <input type="hidden" name="to" value="{{ $to }}">
                            <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                            <input type="hidden" name="kind" value="{{ $kind->value }}">
                            <button class="btn btn-primary" data-busy-label="Issuing…">Issue {{ $docLower }}</button>
                        </form>
                    @endif
                    @if ($issued)
                        <a href="{{ route('invoices.print', $issued) }}" target="_blank" rel="noopener" class="btn btn-primary">Print / save as PDF</a>
                        <a href="{{ whatsapp_url($customer ? null : $distributor->phone, config('pharmic.company')." {$docLower} {$issued->number}\nBill to: {$billTo}\nPeriod: ".$period->format('F Y')."\nUnits ".fmt_num($issued->units).' + bonus '.fmt_num($issued->bonus)."\nTotal: ".fmt_rs($issued->total)) }}" target="_blank" rel="noopener" class="btn">Share on WhatsApp</a>
                        @if ($canCancel && $issued->status === \App\Modules\Billing\Enums\InvoiceStatus::Issued)
                            <a href="#cancel-form" data-drawer="#cancel-form" data-drawer-title="Cancel {{ $issued->number }} with a credit note" class="btn btn-sm">Cancel with a credit note</a>
                            <section id="cancel-form" class="card" aria-labelledby="cn-h" data-drawer-source>
                                <h2 id="cn-h" class="card-title">Cancel {{ $issued->number }} with a credit note</h2>
                                <p class="m-0 text-muted">A credit note reverses {{ $issued->number }} in full ({{ fmt_rs($issued->total) }}). The invoice stays on record marked cancelled, and you can issue a new one for {{ $billTo }}.</p>
                                <form method="post" action="{{ route('invoices.cancel', $issued) }}" class="grid gap-4" data-confirm="Cancel {{ $issued->number }}? A credit note will reverse it in full.">
                                    @csrf
                                    <div class="flex flex-col gap-1.5">
                                        <label for="cn-reason" class="label">Reason</label>
                                        <input id="cn-reason" name="reason" required maxlength="255" class="field" placeholder="e.g. Import was undone and re-posted">
                                    </div>
                                    <div class="flex gap-2">
                                        <button class="btn border-transparent bg-bad text-surface" data-busy-label="Cancelling…">Cancel invoice</button>
                                        <button type="button" class="btn" data-drawer-close>Keep it</button>
                                    </div>
                                </form>
                            </section>
                        @endif
                    @endif
                </div>
                @if ($covered)
                    <p class="m-0 rounded-[12px] bg-warn-soft px-3.5 py-2.5 text-[13px] text-warn" role="note">
                        @if ($covered->customer_id === null)
                            {{ $covered->number }} already covers every customer of {{ $distributor->name }} for {{ $period->format('F Y') }}, so these sales are billed. Cancel it with a credit note to bill customers one by one.
                        @else
                            {{ $covered->number }} is already issued to {{ $covered->customer?->name }}. A distributor-wide {{ $docLower }} would bill those sales twice; keep issuing per customer, or cancel the customer {{ $docLower }}s first.
                        @endif
                    </p>
                @elseif (! $issued)
                    <p class="m-0 text-[12px] text-muted">This is a draft from the confirmed sales. Issuing gives it a number and freezes it, so later changes to rates or imports do not change it.</p>
                @endif
            @else
                <x-empty>{{ $isReturn ? 'No returns' : 'No confirmed sales' }} for {{ $billTo }} in {{ $period->format('F Y') }}.</x-empty>
            @endif
        </section>
    @endif

    <section id="issued" class="card scroll-mt-4" aria-labelledby="list-h">
        <h2 id="list-h" class="card-title card-title-icon"><span class="card-icon" style="--tone: var(--sky-c3)"><x-icon name="receipt" /></span>Issued in {{ $period->format('F Y') }}</h2>
        @if ($month->isNotEmpty())
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th scope="col">Number</th><th scope="col">Type</th><th scope="col">Bill to</th><th scope="col" class="r">Total Rs</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
                    <tbody>
                    @foreach ($month as $inv)
                        <tr>
                            <td class="num font-semibold">{{ $inv->number }}</td>
                            <td>{{ $inv->kind->label() }}</td>
                            <td>{{ $inv->billTo() }}</td>
                            <td class="r">{{ fmt_num($inv->total) }}</td>
                            <td><x-chip :tone="$inv->status === $cancelled ? 'mute' : $inv->kind->tone()">{{ $inv->status->label() }}</x-chip></td>
                            <td class="text-right"><a href="{{ route('invoices.print', $inv) }}" target="_blank" rel="noopener" class="btn btn-sm" aria-label="Open {{ $inv->number }}" data-row-target>Open</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $month->links() }}
        @else
            <x-empty>No invoices issued for {{ $period->format('F Y') }} yet.</x-empty>
        @endif
    </section>
</x-layouts.app>
