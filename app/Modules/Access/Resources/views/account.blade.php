<x-layouts.app title="My account" description="Change your password.">
    @php($me = auth()->user())
    @php($ids = $me->visibleDistributorIds())
    <x-page-header title="My account" sub="Your sign-in details and password." />

    <div class="grid max-w-[1000px] items-start gap-5 lg:grid-cols-2">
    {{-- Who is signed in and what they can see --}}
    <section class="card" aria-labelledby="me-h">
        <div class="flex items-center gap-3.5">
            <span class="flex size-12 flex-none items-center justify-center rounded-full bg-soft text-[18px] font-extrabold text-accent-text" aria-hidden="true">{{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}</span>
            <div class="flex min-w-0 flex-col">
                <h2 id="me-h" class="m-0 truncate text-[18px] font-extrabold">{{ $me->name }}</h2>
                <span class="truncate text-muted">{{ $me->email }}</span>
            </div>
        </div>
        <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-5 gap-y-2.5 text-[14px]">
            <dt class="text-muted">Role</dt><dd class="m-0 font-semibold">{{ $me->roleLabel() }}</dd>
            <dt class="text-muted">Distributors</dt><dd class="m-0">{{ $ids === null ? 'All distributors' : \App\Modules\Distribution\Models\Distributor::whereIn('id', $ids)->orderBy('name')->pluck('name')->join(', ') }}</dd>
            <dt class="text-muted">Member since</dt><dd class="m-0">{{ $me->created_at?->format('j F Y') ?? '–' }}</dd>
        </dl>
        <p class="m-0 text-[12px] text-muted">Your name, email and role are changed by a Super admin under Users &amp; roles.</p>
    </section>

    <section id="password-form" class="card" aria-labelledby="pw-h">
        <h2 id="pw-h" class="card-title">Change password</h2>
        <form method="post" data-ajax action="{{ route('account.password') }}" class="grid gap-4">
            @csrf
            @method('put')
            <div class="flex flex-col gap-1.5">
                <label for="pw-current" class="label">Current password</label>
                <x-password id="pw-current" name="current_password" required autocomplete="current-password" />
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="pw-new" class="label">New password (at least 10 characters)</label>
                <x-password id="pw-new" name="password" required minlength="10" autocomplete="new-password" />
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="pw-confirm" class="label">New password again</label>
                <x-password id="pw-confirm" name="password_confirmation" required minlength="10" autocomplete="new-password" />
            </div>
            <div class="flex gap-2"><button class="btn btn-primary" data-busy-label="Saving…">Change password</button></div>
        </form>
        <p class="m-0 text-[12px] text-muted">Changing it signs you out on your other browsers and devices.</p>
    </section>
    </div>
</x-layouts.app>
