@php($who = $salesmen ? 'salesman' : 'rep')
@php($title = $salesmen ? 'Product salesmen' : 'Product reps')
<x-layouts.app :title="$title">
    <section id="{{ $salesmen ? 'product-salesmen' : 'product-reps' }}" class="card">
        <h2 class="card-title">{{ $title }} · {{ $customer->name }}</h2>
        <form method="post" action="{{ route($salesmen ? 'customers.salesmen.update' : 'customers.products.update', $customer) }}" class="grid gap-4" data-product-reps>
            @csrf @method('put')
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <span class="label">Customer default</span>
                    <b>{{ $salesmen ? 'No salesman' : ($customer->medicalReps->first()?->name ?? 'No medical rep') }}</b>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="rep-start" class="label">Effective from</label>
                    <input id="rep-start" class="field" type="date" name="starts_on" required value="{{ old('starts_on', now()->isSameMonth($period) ? today()->toDateString() : $period->toDateString()) }}">
                </div>
            </div>
            @if ($salesmen)
                <p class="m-0 text-sm text-muted">Choose the salesman credited for each product, or tick several products and apply one salesman. They earn the product's salesman rate per pack on this customer's sales. Later scheduled changes still apply.</p>
                @if ($reps->isEmpty())<p class="m-0 text-sm"><x-chip tone="warn">No active logins have the Salesman role.</x-chip></p>@endif
            @else
                <p class="m-0 text-sm text-muted">Choose a rep beside a product, or tick several products and apply one rep. Changes only affect new postings. Later scheduled changes still apply.</p>
            @endif
            <div class="sticky top-0 z-10 rounded-xl bg-sunk p-3 flex items-center gap-2">
                <select data-native data-group-rep aria-label="{{ ucfirst($who) }} for ticked products" class="field min-w-0 flex-1">
                    <option value="">Choose a {{ $who }}</option>
                    @foreach ($reps as $rep)
                        <option value="{{ $rep->id }}">{{ $rep->name }}</option>
                    @endforeach
                    <option value="default">{{ $salesmen ? 'No salesman' : 'Restore default' }}</option>
                </select>
                <button type="button" data-apply-rep class="btn btn-sm" disabled>Apply (0)</button>
            </div>
            <div>
                @forelse ($products as $product)
                    @php($events = $history->get($product->id, collect()))
                    <div data-product-row class="grid items-center gap-2 border-b border-line py-3 sm:grid-cols-2">
                        <div>
                            <label class="flex min-h-10 items-center gap-2 font-semibold">
                                <input type="checkbox" data-pick-product class="size-4 shrink-0">
                                {{ $product->name }}
                            </label>
                            @foreach ($events as $event)
                                <small class="block text-muted">{{ \Carbon\CarbonImmutable::parse($event->starts_on)->format('d M Y') }} · {{ $event->name ?? ($salesmen ? 'No salesman' : 'Default') }}</small>
                            @endforeach
                        </div>
                        <select data-native class="field min-w-0" name="changes[{{ $product->id }}]" aria-label="{{ ucfirst($who) }} for {{ $product->name }}">
                            <option value="">{{ $events->isEmpty() ? ($salesmen ? 'None' : 'Keep default') : 'No change' }}</option>
                            @foreach ($reps as $rep)
                                <option value="{{ $rep->id }}" @selected(old('changes.'.$product->id) == $rep->id)>{{ $rep->name }}</option>
                            @endforeach
                            <option value="default" @selected(old('changes.'.$product->id) === 'default')>{{ $salesmen ? 'No salesman' : 'Restore default' }}</option>
                        </select>
                    </div>
                @empty
                    <p>No active products to assign.</p>
                @endforelse
            </div>
            @if ($products->isNotEmpty())
                <div class="sticky bottom-0 flex flex-wrap items-center justify-between gap-2 bg-sunk rounded-xl p-3">
                    <span class="text-sm" aria-live="polite" data-change-count></span>
                    <button class="btn btn-primary">Save {{ strtolower($title) }}</button>
                </div>
            @endif
        </form>
    </section>
</x-layouts.app>
