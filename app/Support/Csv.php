<?php

namespace App\Support;

use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reading and offering CSV files people fill in from Excel (saved as CSV). */
final class Csv
{
    /**
     * Rows keyed by column name (lower case, spaces as _), with their row number in the file.
     * $columns maps each wanted key to the header names accepted for it; every key is required.
     *
     * @param  array<string, list<string>>  $columns
     * @return list<array{row: int, values: array<string, string>}>
     */
    public static function read(UploadedFile $file, array $columns, string $template): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        $header = fgetcsv($handle);
        if (! $header) {
            throw new DomainException('The file is empty.');
        }
        $header = array_map(fn ($h) => Str::of(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))->lower()->trim()->replace([' ', '-'], '_')->toString(), $header);

        $index = [];
        foreach ($columns as $key => $names) {
            $i = collect($names)->map(fn ($n) => array_search($n, $header, true))->first(fn ($i) => $i !== false);
            if ($i === null) {
                throw new DomainException("The first row must name the columns {$template}. Download the template to start from.");
            }
            $index[$key] = $i;
        }

        $rows = [];
        $row = 1;
        while (($cells = fgetcsv($handle)) !== false) {
            $row++;
            $values = array_map(fn ($i) => trim((string) ($cells[$i] ?? '')), $index);
            if (implode('', $values) !== '') {
                $rows[] = ['row' => $row, 'values' => $values];
            }
        }
        fclose($handle);

        return $rows;
    }

    /** A number as typed in Excel ("1,250.50", "(300)" for minus), or null if it isn't one. */
    public static function number(string $value): ?float
    {
        $v = str_replace([',', ' ', 'Rs', 'rs'], '', $value);
        if (preg_match('/^\((.+)\)$/', $v, $m)) {
            $v = '-'.$m[1];
        }

        return is_numeric($v) ? (float) $v : null;
    }

    /** Throws one message listing the first few problems, so nothing is half saved. */
    public static function failIf(array $errors): void
    {
        if ($errors) {
            throw new DomainException(implode(' ', array_slice($errors, 0, 8)).(count($errors) > 8 ? ' …and '.(count($errors) - 8).' more.' : ''));
        }
    }

    /** @param  iterable<array>  $rows */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names in Urdu or with accents correctly
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
