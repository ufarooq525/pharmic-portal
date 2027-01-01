<details class="menu relative rep-pdf">
    <summary class="btn list-none"><x-icon name="download" :size="16" /> PDF <span aria-hidden="true">▾</span></summary>
    <div class="menu-list absolute right-0 z-30 mt-1.5 flex flex-col rounded-2xl border border-line bg-surface p-1.5 shadow-lg">
        <p class="m-0 p-2 text-[13px] text-muted">{{ $pdfNote }}</p>
        <x-pdf-actions :url="$pdfUrl" menu />
    </div>
</details>
