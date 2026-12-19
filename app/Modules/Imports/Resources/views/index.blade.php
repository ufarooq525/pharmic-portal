@php
    $confirmed = \App\Modules\Imports\Enums\ImportStatus::Confirmed;
    $layouts = \App\Modules\Imports\Enums\ReportLayout::options();
    $canUpload = auth()->user()->can('imports.upload');
    $q = ['period' => $period->format('Y-m')];
    $month = $period->format('F Y');
    $current = $distributors->firstWhere('id', $selected)
        ?? $distributors->first(fn ($d) => $confirmedFiles->has($d->id))
        ?? $distributors->first(fn ($d) => $imports->has($d->id))
        ?? $distributors->first();
    $currentImport = $current ? $imports->get($current->id) : null;
    $otherMonths = $months->except($q['period']);
    $suggested = $otherMonths->first(fn ($row) => $row->confirmed > 0) ?? $otherMonths->first();
    if ($suggested && $confirmedFiles->isEmpty()) {
        $otherMonths = $otherMonths->sortByDesc(fn ($row) => $row === $suggested);
    }
@endphp
<x-layouts.app title="Distributor files" description="Upload and review distributor customer-wise files for {{ $period->format('F Y') }}.">
    <x-page-header title="Distributor files" sub="Choose the month covered by the sales report. A PDF uploaded later still belongs to its sales month." />
    @include('imports::_file-months')

    <div class="flex flex-wrap items-start gap-5">
        <div class="flex w-full flex-col gap-4 xl:max-w-[365px] xl:flex-[1_1_320px]">
        <nav aria-label="Distributors" class="flex flex-col gap-1 rounded-[20px] bg-surface p-2.5 shadow-[var(--sky-shadow)] max-xl:max-h-56 max-xl:overflow-y-auto">
            <h2 class="m-0 px-3 py-1 text-sm font-bold">1. Choose a distributor</h2>
            @foreach ($distributors as $d)
                @php($import = $imports->get($d->id))
                @php([$label, $tone] = $import ? [$import->status->label(), $import->status->tone()] : ['Not received · '.$period->format('M'), 'mute'])
                <a href="{{ route('imports.index', $q + ['distributor' => $d->id]) }}" @if ($current?->id === $d->id) aria-current="page" @endif
                   class="flex min-h-14 min-w-0 shrink-0 items-center justify-between gap-2.5 rounded-[14px] border-2 px-3 py-2.5 text-ink no-underline {{ $current?->id === $d->id ? 'border-accent bg-soft' : 'border-transparent hover:bg-sunk' }}">
                    <span class="flex min-w-0 flex-col"><b class="break-words font-bold">{{ $d->name }}</b><span class="text-[13px] text-muted">{{ $d->city }}</span>
                        @if ($import)
                            <span class="text-[12px] text-muted">Uploaded {{ fmt_timestamp($import->created_at) }}</span>
                        @endif
                    </span>
                    <x-chip :tone="$tone" class="whitespace-nowrap">{{ $label }}</x-chip>
                </a>
            @endforeach
        </nav>
        </div>

        <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
            @if ($current && $currentImport)
                <section class="card" aria-labelledby="cur-h">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex flex-col gap-1">
                            <h2 id="cur-h" class="m-0 text-[22px] font-extrabold tracking-[-0.015em]">{{ $current->name }} · {{ $period->format('F Y') }}</h2>
                            <span class="text-muted"><span class="block font-semibold">Uploaded {{ fmt_timestamp($currentImport->created_at) }}</span>{{ $currentImport->original_name }} · {{ $currentImport->layout?->label() }} · {{ fmt_num($currentImport->parsed_units) }} units · {{ count($currentImport->customers) }} customers</span>
                        </div>
                        <x-chip :tone="$currentImport->status->tone()" class="text-[13px]">{{ $currentImport->status->label() }}</x-chip>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if (!$currentImport->isConfirmed() && $confirmedFiles->has($current->id))
                            <p class="w-full text-sm text-muted">This replacement is awaiting review. The previous confirmed file still supplies the sales figures.</p>
                            <a class="btn" href="{{ route('imports.show', [$confirmedFiles->get($current->id)] + $q) }}">View confirmed sales</a>
                        @endif
                        <a href="{{ route('imports.show', [$currentImport] + $q) }}" class="btn btn-primary">{{ $currentImport->status === $confirmed ? 'View customer sales' : 'Review sales' }}</a>
                        <a href="{{ route('imports.file', $currentImport) }}" class="btn">Open the PDF</a>
                        @if ($currentImport->status === $confirmed && auth()->user()->can('imports.revert'))
                            <form method="post" data-ajax class="action-apart" action="{{ route('imports.reverse', $currentImport) }}" data-confirm="Revert {{ possessive($current->name) }} {{ $period->format('F') }} import and remove the file? Its sales come out of the reports. Invoices, stock and incentive are not affected.">
                                @csrf
                                <input type="hidden" name="remove_file" value="1">
                                <button class="btn btn-destructive" data-busy-label="Reverting…">Revert and remove</button>
                            </form>
                        @elseif ($currentImport->status !== $confirmed && $canUpload)
                            <form method="post" data-ajax class="action-apart" action="{{ route('imports.discard', $currentImport) }}" data-confirm="Discard this file? Nothing has been posted from it.">
                                @csrf
                                @method('delete')
                                <button class="btn btn-destructive" data-busy-label="Discarding…">Discard</button>
                            </form>
                        @endif
                    </div>
                    @php($failed = collect($currentImport->checks)->reject(fn ($c) => $c['ok']))
                    @if ($failed->isNotEmpty() && $currentImport->status !== $confirmed)
                        <div class="flex items-start gap-2.5 rounded-[14px] bg-bad-soft px-3.5 py-3 font-semibold text-bad" role="alert">
                            <span aria-hidden="true" class="font-extrabold">✕</span>
                            <span>Wrong file? {{ $failed->pluck('message')->join(' ') }} Upload the right one below; it replaces this file.</span>
                        </div>
                    @elseif ($currentImport->status !== $confirmed && $canUpload)
                        <p class="m-0 text-[13px] text-muted">Wrong file? Upload another below; it replaces this one.</p>
                    @endif
                </section>
            @endif

            @if ($current && $canUpload && ($currentImport?->status !== $confirmed))
                <form id="upload" method="post" action="{{ route('imports.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4" data-upload>
                    @csrf
                    <input type="hidden" name="distributor_id" value="{{ $current->id }}">
                    <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="card-title">2. {{ $currentImport ? 'Replace the file' : 'Upload sales' }} for {{ $current->name }}</h2>
                            <p class="m-0 text-muted">The report must cover {{ $period->format('F Y') }}.</p>
                        </div>
                        <button type="button" class="btn btn-sm" data-expand-to-period>Change month</button>
                    </div>
                    <label for="file" data-dropzone class="relative flex focus-within:ring-2 focus-within:ring-accent min-h-[200px] cursor-pointer flex-col items-center justify-center gap-2.5 rounded-[20px] border-2 border-dashed border-line2 bg-surface p-6 text-center transition-colors data-[over]:border-accent data-[over]:bg-soft">
                        <span class="flex size-16 items-center justify-center rounded-[20px] bg-soft text-accent-text">
                            <svg aria-hidden="true" width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4"/><path d="m7 9 5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg>
                        </span>
                        <span class="text-[20px] font-extrabold">Choose a PDF or drop it here</span>
                        <span class="text-muted">Expected format: {{ $current->layout?->label() ?? 'not known yet, the portal will detect it' }}</span>
                        <span data-file-name class="hidden rounded-full bg-seg px-3 py-1 text-[13px] font-bold"></span>
                        <input id="file" name="file" type="file" accept="application/pdf,.pdf" required class="absolute size-px opacity-0">
                    </label>

                    {{-- Shown by app.js while the file uploads and is read, like the approved prototype. --}}
                    <section data-upload-progress class="card hidden" aria-live="polite">
                        <h2 class="m-0 text-[20px] font-extrabold">Reading <span data-progress-file></span></h2>
                        <div class="flex flex-col gap-1.5">
                            <div class="flex justify-between text-[13px] font-bold"><span data-progress-label>Uploading</span><span data-progress-pct class="num">0%</span></div>
                            <span class="bar-track"><span data-progress-bar class="bar-fill block w-0 transition-[width]"></span></span>
                        </div>
                        <ol data-progress-steps class="m-0 flex list-none flex-col gap-3 p-0">
                            @foreach (['Recognising the layout', 'Reading the header', 'Reading customers and lines', 'Checking against the grand total'] as $i => $label)
                                <li class="flex items-start gap-3 opacity-55" data-step>
                                    <span data-step-dot class="flex size-7 flex-none items-center justify-center rounded-full bg-seg text-[13px] font-extrabold text-nav">{{ $i + 1 }}</span>
                                    <span class="flex flex-col"><b class="font-bold">{{ $label }}</b><span data-step-result class="font-mono text-[13px] text-muted"></span></span>
                                </li>
                            @endforeach
                        </ol>
                    </section>
                    <div data-upload-errors class="hidden rounded-[14px] bg-bad-soft px-3.5 py-3 font-semibold text-bad" role="alert"></div>

                    <div class="flex flex-wrap items-end gap-3" data-upload-controls>
                        <button class="btn btn-primary" data-busy-label="Reading…">Upload and check PDF</button>
                        <span class="text-[13px] text-muted">Up to 10 MB. Nothing changes reports until it is confirmed.</span>
                    </div>
                </form>
            @elseif (! $current)
                <x-empty>No distributors are available for your account.</x-empty>
            @elseif (! $canUpload && ! $currentImport)
                <x-empty>No file from {{ $current?->name }} for {{ $period->format('F Y') }} yet.</x-empty>
            @endif
        </div>
    </div>
    @if ($recent->isNotEmpty())
        {{-- Last files uploaded, any month --}}
        <section class="grid gap-1 rounded-[20px] bg-surface p-2.5 shadow-[var(--sky-shadow)] sm:grid-cols-2 xl:grid-cols-3" aria-labelledby="recent-h">
            <h2 id="recent-h" class="col-span-full m-0 px-3 pt-1.5 pb-1 text-[13px] font-extrabold tracking-[0.06em] text-muted uppercase">Recent files · All months</h2>
            @foreach ($recent as $r)
                <a href="{{ route('imports.show', [$r, 'period' => $r->period->format('Y-m')]) }}" class="flex min-w-0 items-center justify-between gap-2.5 rounded-[12px] px-3 py-2 text-ink no-underline hover:bg-sunk">
                    <span class="flex min-w-0 flex-col"><b class="break-words text-[13.5px]">{{ $r->distributor->name }}</b><span class="text-[13px] text-muted">{{ $r->period->format('M Y') }} · Uploaded {{ fmt_timestamp($r->created_at) }}</span></span>
                    <x-chip :tone="$r->status->tone()" class="whitespace-nowrap">{{ $r->status->label() }}</x-chip>
                </a>
            @endforeach
        </section>
    @endif
</x-layouts.app>
