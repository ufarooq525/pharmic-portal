{{-- Search box above the People or Roles table (?q=, same tab). --}}
<form method="get" action="{{ route('users.index') }}" class="mt-4 flex flex-wrap items-end gap-2" role="search">
    <x-keep-page-size />
    @if ($tabValue)<input type="hidden" name="tab" value="{{ $tabValue }}">@endif
    <div class="flex min-w-0 flex-1 flex-col gap-1.5">
        <label for="list-q" class="label">Search</label>
        <x-search-box id="list-q" :value="$search" :placeholder="$placeholder" />
    </div>
    <button class="btn">Search</button>
</form>
