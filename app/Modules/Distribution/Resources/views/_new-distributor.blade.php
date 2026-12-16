<section id="add-distributor" class="card" data-drawer-source>
    <h2 class="card-title">Add distributor</h2>
    <form method="post" action="{{ route('distributors.store') }}" class="grid gap-4 sm:grid-cols-2">
        @csrf
        <label class="label flex flex-col gap-1.5 sm:col-span-2">Distributor name
            <input class="field" name="name" required maxlength="120" autocomplete="organization">
        </label>
        <label class="label flex flex-col gap-1.5">City
            <input class="field" name="city" required maxlength="80">
        </label>
        <label class="label flex flex-col gap-1.5">Phone (optional)
            <input class="field" name="phone" maxlength="30" type="tel">
        </label>
        @include('distribution::_opening', ['opening' => 0])
        <p class="m-0 text-sm text-muted sm:col-span-2">The first confirmed file sets the report format. You can edit the file profile later.</p>
        <div class="flex gap-2 sm:col-span-2">
            <button class="btn btn-primary">Add distributor</button>
            <button type="button" class="btn" data-drawer-close>Cancel</button>
        </div>
    </form>
</section>
