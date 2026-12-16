{{-- Signature lines and "Printed on" for printed documents (M5). $signatures: list of labels. --}}
<footer class="print-footer mt-6 flex flex-col gap-6 break-inside-avoid">
    <div class="grid gap-8" style="grid-template-columns: repeat({{ count($signatures) }}, minmax(0, 1fr))">
        @foreach ($signatures as $who)
            <div class="flex flex-col gap-1.5 pt-10">
                <span class="border-t border-ink"></span>
                <span class="text-[13px] font-bold">{{ $who }}</span>
                <span class="text-[13px] text-muted">Name, signature and date</span>
            </div>
        @endforeach
    </div>
    <p class="m-0 text-[12px] text-muted">Printed on {{ now()->format('d-m-Y H:i') }}{{ auth()->user() ? ' by '.auth()->user()->name : '' }} · {{ \App\Support\Company::get()->name }}</p>
</footer>
