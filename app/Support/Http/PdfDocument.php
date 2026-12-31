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

        [$numeric, $money, $weights] = self::columns($headings, $rows);

        return self::render('pdf.table', compact('title', 'groups', 'headings', 'rows', 'numeric', 'money', 'weights'), $name, $portrait);
    }

    /** A plain number, not a code or phone written with a leading zero. */
    private static function isAmount(mixed $value): bool
    {
        return is_numeric($value) && ! preg_match('/^-?0\d/', (string) $value);
    }

    /**
     * Per column: numeric (right-aligned, heading too), money (shown as 1,234.50), and a width weight from its content.
     * A numeric column is money when it has decimals or its heading names an amount; codes and counts stay as written.
     *
     * @return array{0: array<int, bool>, 1: array<int, bool>, 2: array<int, float>}
     */
    private static function columns(array $headings, $rows): array
    {
        $numeric = $money = $weights = [];
        foreach ($headings as $i => $heading) {
            $values = $rows->pluck($i)->filter(fn ($v) => $v !== null && $v !== '');
            $numeric[$i] = $values->isNotEmpty() && $values->every(fn ($v) => self::isAmount($v));
            $money[$i] = $numeric[$i] && ($values->contains(fn ($v) => str_contains((string) $v, '.'))
                || preg_match('/amount|balance|opening|closing|due|received|invoiced|paid|total|sales|value|price|incentive|discount|debit|credit|\(rs\)|\brs\b/i', $heading));
            $longest = $values->map(fn ($v) => mb_strlen($money[$i] ? number_format((float) $v, 2) : (string) $v))->sort()->values();
            // The 90th percentile, so one long name does not widen the whole column; headings wrap by word.
            $content = (float) ($longest->get((int) floor(max(0, $longest->count() - 1) * 0.9)) ?? 0);
            $word = (float) collect(preg_split('/\s+/', (string) $heading))->map(fn ($w) => mb_strlen($w))->max();
            $weights[$i] = min(28, max(5, $content, $word));
        }

        return [$numeric, $money, $weights];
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
