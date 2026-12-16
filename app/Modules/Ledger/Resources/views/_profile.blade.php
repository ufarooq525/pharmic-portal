<section id="ledger-profile" class="card" data-drawer-source data-drawer-size="narrow">
    <h2 class="card-title">Account details · {{ $current->name() }}</h2>
    <form method="post" action="{{ route('ledger.profile', ['key' => $current->key()]) }}" class="grid gap-4">
        @csrf
        @method('PUT')
        <label class="label">Categories
            <input type="text" class="field" name="categories" maxlength="500" value="{{ implode(', ', $profile->ledger_categories ?? []) }}" placeholder="Pharmacy, Retailer">
        </label>
        <p class="text-muted text-sm">Separate categories with commas. You can add your own, such as Hospital or Clinic.</p>
        @can($current->statusPermission())
        <label class="label">Account status
            <select class="field" name="active" data-native>
                <option value="1" @selected($profile->ledger_active)>Active</option>
                <option value="0" @selected(! $profile->ledger_active)>Inactive</option>
            </select>
        </label>
        <p class="text-muted text-sm">Status is for filtering only. It does not block transactions or change past statements.</p>
        @endcan
        <button class="btn btn-primary">Save details</button>
    </form>
</section>
