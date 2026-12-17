<?php

namespace App\Support\Http;

use App\Support\Company;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PdfDocument
{
    /** Only the already authorised rows used by the Excel export are passed here. */
    public static function table(string $name, array $headings, iterable $rows, ?string $title = null): StreamedResponse
    {
        $title ??= Str::headline(pathinfo($name, PATHINFO_FILENAME));
        $headings = array_values($headings);
        $portrait = count($headings) <= 6;
        $rows = collect($rows)->map(fn ($row) => array_values($row));
        $columns = array_keys($headings);
        // Repeat identifying columns and row numbers across wide financial reports.
        $groups = count($columns) > 13
            ? array_map(fn ($part) => [...array_slice($columns, 0, 4), ...$part], array_chunk(array_slice($columns, 4), 6))
            : [$columns];

        return self::render('pdf.table', compact('title', 'groups', 'headings', 'rows'), $name, $portrait);
    }

    public static function render(string $view, array $data, string $name, bool $portrait = true): StreamedResponse
    {
        $company = Company::get();
        if (! array_key_exists('logo', $data) || ($data['logo'] && ! str_starts_with($data['logo'], 'data:'))) {
            $path = ($data['logo'] ?? null) === asset('images/pharmic-lh-logo.svg') ? null : $company->logoPath;
            $disk = Storage::disk('local');
            $data['logo'] = $path && $disk->exists($path)
                ? 'data:'.$disk->mimeType($path).';base64,'.base64_encode($disk->get($path))
                : 'data:image/svg+xml;base64,'.base64_encode(file_get_contents(public_path('images/pharmic-lh-logo.svg')));
        }
        $html = view($view, ['pdf' => true, 'company' => $company] + $data)->render();
        $pdf = new Dompdf(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false]);
        $pdf->setPaper('A4', $portrait ? 'portrait' : 'landscape');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 90, $canvas->get_height() - 25, '{PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('Helvetica'), 8);
        $filename = (Str::slug(pathinfo($name, PATHINFO_FILENAME)) ?: 'document').'.pdf';

        return response()->streamDownload(static function () use ($pdf) {
            echo $pdf->output();
        }, $filename, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
