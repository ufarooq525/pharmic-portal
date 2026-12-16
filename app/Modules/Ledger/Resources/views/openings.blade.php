<x-layouts.app title="Opening balances" description="Go-live figures: what each account owed and each product's stock on day one.">
    <x-page-header title="Opening balances" sub="The figures the portal starts from on go-live day: what each distributor and direct customer owed you, and how much of each product you had. Download a template, fill it in Excel, save it as CSV and upload it. You can upload again to correct it." />

    <x-flash :summary="false" />
    @error('file')<div role="alert" class="rounded-2xl bg-bad-soft px-4 py-3 text-bad">{{ $message }}</div>@enderror

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="card flex flex-col gap-4" aria-labelledby="ob-h">
            <div>
                <h2 id="ob-h" class="card-title">1. Account balances</h2>
                <p class="m-0 text-[13px] text-muted">What each distributor and direct customer owed on go-live day, from your books. Use a minus for money they paid in advance. Leave a balance blank to keep it as it is.</p>
            </div>

            <div class="grid grid-cols-2 gap-2.5">
                <x-kpi label="Accounts with a balance" :value="$withBalance.' of '.$accountCount" />
                <x-kpi label="Opening balances total" :value="fmt_rs($balanceTotal)" />
            </div>

            @error('balances')<div role="alert" class="rounded-2xl bg-bad-soft px-4 py-3 text-bad">{{ $message }}</div>@enderror

            <form method="post" action="{{ route('openings.balances') }}" enctype="multipart/form-data" class="flex flex-col gap-3 rounded-[14px] bg-sunk px-3.5 py-3">
                @csrf
                <a href="{{ route('openings.balances.template') }}" class="text-[13px] font-bold">Download the template (every account, with today’s opening balances)</a>
                <label for="ob-file" class="label">Filled-in file (CSV)</label>
                <input id="ob-file" name="file" type="file" accept=".csv,text/csv" required class="text-[13px] file:mr-3 file:rounded-[10px] file:border-0 file:bg-seg file:px-3 file:py-2 file:font-bold file:text-ink">
                <span class="text-[13px] text-muted">Columns: account (keep it as it is), name, type, opening_balance. If any row is wrong, nothing is saved and you’re told which row.</span>
                <div><button class="btn btn-primary" data-busy-label="Saving…">Upload balances</button></div>
            </form>
        </section>

        <section class="card flex flex-col gap-4" aria-labelledby="os-h">
            <div>
                <h2 id="os-h" class="card-title">2. Starting stock</h2>
                <p class="m-0 text-[13px] text-muted">Units of each product in your warehouse on go-live day. Stock goes down from here as you invoice. A product left blank keeps its starting stock; 0 clears it.</p>
            </div>

            <div class="grid grid-cols-2 gap-2.5">
                <x-kpi label="Products with starting stock" :value="(int) $stock->products.' of '.$productCount" />
                <x-kpi label="Starting units" :value="fmt_num((float) $stock->units)" :note="$stock->first_on ? 'from '.\Carbon\CarbonImmutable::parse($stock->first_on)->format('j M Y').($stock->last_on !== $stock->first_on ? ' (dates differ)' : '') : 'none yet'" />
            </div>

            @error('stock')<div role="alert" class="rounded-2xl bg-bad-soft px-4 py-3 text-bad">{{ $message }}</div>@enderror

            <form method="post" action="{{ route('openings.stock') }}" enctype="multipart/form-data" class="flex flex-col gap-3 rounded-[14px] bg-sunk px-3.5 py-3">
                @csrf
                <a href="{{ route('openings.stock.template') }}" class="text-[13px] font-bold">Download the template (every product, with today’s starting stock)</a>
                <div class="flex flex-col gap-1.5">
                    <label for="os-date" class="label">Go-live date</label>
                    <input id="os-date" name="starts_on" type="date" required max="{{ now()->toDateString() }}" value="{{ old('starts_on', $stock->first_on ? \Carbon\CarbonImmutable::parse($stock->first_on)->toDateString() : now()->startOfMonth()->toDateString()) }}" class="field max-w-56" @error('starts_on') aria-invalid="true" aria-describedby="os-date-err" @enderror>
                    @error('starts_on')<span id="os-date-err" class="text-[13px] text-bad">{{ $message }}</span>@enderror
                </div>
                <label for="os-file" class="label">Filled-in file (CSV)</label>
                <input id="os-file" name="file" type="file" accept=".csv,text/csv" required class="text-[13px] file:mr-3 file:rounded-[10px] file:border-0 file:bg-seg file:px-3 file:py-2 file:font-bold file:text-ink">
                <span class="text-[13px] text-muted">Columns: product (code), product_name, units. The stock counts from the go-live date.</span>
                <div><button class="btn btn-primary" data-busy-label="Saving…">Upload starting stock</button></div>
            </form>
        </section>
    </div>

    <p class="text-[13px] text-muted">Reopen closed months before correcting balances or opening stock. Each upload appears in the activity log.</p>

    @if (auth()->user()->isOwner())
        <details class="rounded-xl border border-bad/30 p-3" @if ($errors->has('confirm')) open @endif>
            <summary class="font-bold text-bad">Danger zone</summary>
        <section class="card flex flex-col gap-3 border border-bad/30" aria-labelledby="ct-h">
            <div>
                <h2 id="ct-h" class="card-title">Clear test data</h2>
                <p class="m-0 text-[13px] text-muted">Before go-live, remove everything entered while testing: {{ $testData['imports'] }} {{ str('import')->plural($testData['imports']) }} and their files, {{ $testData['invoices'] }} {{ str('invoice')->plural($testData['invoices']) }} and credit notes, {{ $testData['payments'] }} {{ str('payment')->plural($testData['payments']) }}, all stock (receipts, invoiced units and starting stock), payroll adjustments, closed months, opening balances, and all {{ $testData['customers'] }} {{ str('customer')->plural($testData['customers']) }} (direct customers and the distributors’ customers from the files, with their medical reps).</p>
                <p class="m-0 mt-1 text-[13px] text-muted"><b class="text-ink">Kept:</b> products and rates, distributors and file formats, product-name links, medical reps, users, roles, company settings and the activity log.</p>
            </div>
            @error('confirm')<div role="alert" class="rounded-2xl bg-bad-soft px-4 py-3 text-bad">{{ $message }}</div>@enderror
            <form method="post" action="{{ route('openings.clear') }}" class="flex flex-wrap items-end gap-3" data-confirm="Clear all test data? This can’t be undone.">
                @csrf
                <div class="flex flex-col gap-1.5">
                    <label for="ct-confirm" class="label">Type CLEAR to confirm</label>
                    <input id="ct-confirm" name="confirm" required autocomplete="off" class="field max-w-48" @error('confirm') aria-invalid="true" @enderror>
                </div>
                <button class="btn bg-bad text-white" data-busy-label="Clearing…">Clear test data</button>
            </form>
            <p class="m-0 text-[13px] text-muted">This can’t be undone. Only a Super admin sees this, and it is written to the activity log.</p>
        </section>
        </details>
    @endif
</x-layouts.app>
