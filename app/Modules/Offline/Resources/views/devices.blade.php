<x-layouts.app title="Offline devices">
    <x-page-header title="Offline devices" sub="Approve only a request number you have verified with the staff member.">
        <a class="btn" data-no-soft href="{{ asset('offline/index.html') }}">Offline work</a>
    </x-page-header>
    <section class="card flex flex-col gap-4">
        <p class="text-sm text-muted">Revoking blocks all new downloads and posting. A disconnected browser can use its last encrypted copy for up to 24 hours after refresh. Revocation keeps pending drafts on the device.</p>
        @forelse ($devices as $device)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line py-3">
                <div><b>#{{ $device->id }} · {{ $device->name }}</b><p class="text-sm">{{ $device->staff }} · Requested {{ fmt_timestamp($device->created_at) }}</p></div>
                <form method="post" action="{{ route('offline.decide',$device->id) }}" class="flex flex-wrap items-center gap-3">
                    @csrf
                    <strong>{{ ucfirst($device->status) }}</strong>
                    @unless ($device->status==='approved')<button class="btn btn-primary" name="status" value="approved">Approve</button>@endunless
                    @unless ($device->status==='revoked')<button class="btn" name="status" value="revoked">{{ $device->status==='pending'?'Decline':'Revoke' }}</button>@endunless
                </form>
            </div>
        @empty
            <x-empty>No offline access requests yet.</x-empty>
        @endforelse
        {{ $devices->links() }}
    </section>
</x-layouts.app>
