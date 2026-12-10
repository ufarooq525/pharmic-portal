<?php

namespace App\Modules\Imports\Repositories;

use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Parsers\CustomerRegion;
use App\Modules\Imports\Parsers\PdfText;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Where a customer sits in an import's original PDF: the page it is on, and the bands of that page
 * that hold its lines (shown as pictures on the review drawer). Read with poppler and cached per file.
 */
class ImportPdfRepository
{
    /** Where the customer sits on its page; read once per file and customer, kept for a day. */
    public function bandsOf(Import $import, int $index, int $page): array
    {
        $key = "import:{$import->id}:customer:{$index}:p{$page}:bands";
        if (Cache::has($key)) {
            return Cache::get($key);
        }

        // Found by how the PDF prints them: a corrected customer by what was read.
        $all = collect($import->customers)->map(fn ($c) => ['name' => ($c['original'] ?? $c)['name'], 'code' => ($c['original'] ?? $c)['code'] ?? null]);
        $me = $all[$index];
        try {
            $bands = CustomerRegion::bands(Storage::path($import->file_path), $page, $import->layout->value, $me['name'], $me['code'], $all->forget($index)->values()->all());
        } catch (RuntimeException) {
            return [];   // not kept: a file that couldn't be read is tried again next time
        }

        // Only a found customer is kept, so a later fix (or a missing binary installed) shows straight away.
        if ($bands !== []) {
            Cache::put($key, $bands, now()->addDay());
        }

        return $bands;
    }

    /**
     * The page a customer appears on (by its code, otherwise its name), or null. The page text is read
     * once per file and kept for a day; a file that can't be read just opens on page 1.
     */
    public function pageOf(Import $import, array $customer): ?int
    {
        $normal = fn (string $s) => preg_replace('/\s+/', ' ', mb_strtolower($s));
        $pages = Cache::remember("import:{$import->id}:pages", now()->addDay(), function () use ($import, $normal) {
            try {
                return Storage::exists($import->file_path) ? array_map($normal, PdfText::pages(Storage::path($import->file_path))) : [];
            } catch (RuntimeException) {
                return [];
            }
        });

        foreach (array_filter([$customer['code'] ?? null, $customer['name'] ?? null]) as $needle) {
            $needle = $normal((string) $needle);
            foreach ($pages as $i => $text) {
                if ($needle !== '' && preg_match('/(?<![\p{L}\d])'.preg_quote($needle, '/').'(?![\p{L}\d])/u', $text)) {
                    return $i + 1;
                }
            }
        }

        return null;
    }

    /** One band of a customer's page as a PNG, or null when there is no such band or it can't be drawn. */
    public function bandImage(Import $import, int $index, int $page, int $band): ?string
    {
        $box = $this->bandsOf($import, $index, $page)[$band] ?? null;
        if ($box === null) {
            return null;
        }

        try {
            return PdfText::renderBand(Storage::path($import->file_path), $page, $box['x0'], $box['top'], $box['x1'], $box['bottom']);
        } catch (RuntimeException) {
            return null;
        }
    }
}
