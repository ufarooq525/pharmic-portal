<?php

namespace App\Modules\Imports\Parsers;

/**
 * Where one customer sits on a page of a distributor file, as bands of the page (in PDF points),
 * so the review drawer can show just that part.
 *
 * The customer's band runs from the first line that names it (by name, or by code on total lines) to
 * one line after the last, stopping before the next customer. The product grid prints one row per
 * customer under product columns, so there the column headings come first as a band of their own.
 */
final class CustomerRegion
{
    private const LINE = 11.0;   // a printed line is about 11pt high in these reports

    /**
     * @param  list<array{name: string, code: ?string}>  $others  the file's other customers
     * @return list<array{top: float, bottom: float, x0: float, x1: float}> bands, top to bottom (empty when not found)
     */
    public static function bands(string $path, int $page, string $layout, string $name, ?string $code, array $others): array
    {
        $lines = PdfText::wordLines($path)[$page - 1] ?? [];
        if ($lines === []) {
            return [];
        }

        $mine = array_keys(array_filter($lines, fn ($l) => self::names($l, $name, $code)));
        if ($mine === []) {
            return [];
        }

        $first = $mine[0];
        $last = end($mine);
        $end = min($last + 1, count($lines) - 1);

        // Stop before the next customer, however it is printed.
        for ($i = $first + 1; $i <= $end; $i++) {
            if (! in_array($i, $mine, true) && collect($others)->contains(fn ($o) => self::names($lines[$i], $o['name'], $o['code']))) {
                $end = $i - 1;
                break;
            }
        }

        $words = array_merge(...$lines);
        $x0 = max(0, min(array_column($words, 'x0')) - 8);
        $x1 = max(array_column($words, 'x1')) + 8;
        // A printed row can come out as two text lines a few points apart (wrapped headings): keep them together.
        $bottomOf = function (int $i) use ($lines) {
            while (isset($lines[$i + 1]) && $lines[$i + 1][0]['top'] - $lines[$i][0]['top'] < 6) {
                $i++;
            }

            return isset($lines[$i + 1]) ? min($lines[$i + 1][0]['top'] - 1, $lines[$i][0]['top'] + self::LINE + 2) : $lines[$i][0]['top'] + self::LINE + 2;
        };
        $band = ['top' => max(0, $lines[$first][0]['top'] - 4), 'bottom' => $bottomOf($end), 'x0' => $x0, 'x1' => $x1];

        if ($layout !== 'matrix') {
            return [$band];
        }

        // The grid's column headings: the "Customer Name" line and the product names printed above it.
        foreach ($lines as $i => $line) {
            $text = implode(' ', array_column($line, 'text'));
            if ($i < $first && str_contains($text, 'Customer') && str_contains($text, 'Name')) {
                $top = $line[0]['top'];
                $j = $i;
                while ($j > 0 && $top - $lines[$j - 1][0]['top'] < self::LINE + 6 && ! preg_match('/Date|Page|Group/', implode(' ', array_column($lines[$j - 1], 'text')))) {
                    $top = $lines[--$j][0]['top'];
                }

                return [['top' => max(0, $top - 4), 'bottom' => $bottomOf($i), 'x0' => $x0, 'x1' => $x1], $band];
            }
        }

        return [$band];
    }

    /** Whether a printed line names this customer: its whole name, a wrapped start of it, or its code on a total line. */
    private static function names(array $line, string $name, ?string $code): bool
    {
        $squash = fn (string $s) => preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($s));
        $text = implode(' ', array_column($line, 'text'));
        $wanted = $squash($name);

        if ($wanted !== '' && str_contains($squash($text), $wanted)) {
            return true;
        }

        if ($code !== null && $code !== '' && preg_match('/(Code:?\s*|Customer\s*:\s*)'.preg_quote($code, '/').'\b/', $text)) {
            return true;
        }

        // A grid row whose name wraps: the words before the first figure start the customer's name.
        $lead = $squash(implode('', array_column(array_filter($line, fn ($w) => ! preg_match('/^-?[\d,.]+$/', $w['text'])), 'text')));
        $hasFigures = count(array_filter($line, fn ($w) => preg_match('/^-?[\d,.]+$/', $w['text']))) >= 3;

        return $hasFigures && strlen($lead) >= 6 && str_starts_with($wanted, $lead);
    }
}
