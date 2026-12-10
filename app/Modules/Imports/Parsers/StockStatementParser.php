<?php

namespace App\Modules\Imports\Parsers;

/**
 * "Stock and Sales Statement (T.P)" (Friends): one row per product with trade price, opening stock,
 * receipts, sales, returns and net sale (each quantity with its bonus), net sale value, transfers,
 * closing stock and its value, then today's sale, last month's and the variance.
 *
 * The plain text comes out with columns crossed between rows, so rows are read from word positions.
 * The report prints its totals in rupees only ("Company Total:"), so the rows are checked against the
 * printed net sale value and closing stock value, and each row against its own arithmetic.
 *
 * Returns the same shape as StockReportParser::read().
 */
final class StockStatementParser
{
    /** The 19 figures after the trade price, in the order printed. */
    private const COLUMNS = [
        'opening_units', 'purchase_units', 'purchase_bonus', 'total_units', 'sale_units', 'sale_bonus',
        'return_units', 'return_bonus', 'net_units', 'net_bonus', 'net_value', 'transfer_in', 'transfer_out',
        'closing_units', 'closing_value', 'today_units', 'previous_month_units', 'variance_units', 'variance_percent',
    ];

    /** The "Company Total:" line, all in rupees. */
    private const TOTAL_COLUMNS = [
        'opening_value', 'purchase_value', 'total_value', 'sale_value', 'return_value', 'net_value',
        'transfer_in_value', 'transfer_out_value', 'closing_value', 'today_value', 'previous_month_value',
    ];

    /** Grand-total figures that the rows also print, so the two can be compared. */
    private const CHECKED = ['net_value', 'closing_value'];

    private const NUM = '/^-?\d[\d,]*(?:\.\d+)?%?$/';

    public static function matches(string $text): bool
    {
        return (bool) preg_match('/Stock\s+and\s+Sales\s+Statement/i', $text);
    }

    /** @return array{distributor_in_file: string, period_from: ?string, period_to: ?string, items: list<array<string, mixed>>, printed: ?array<string, float>, unread: list<string>} */
    public function read(string $path, string $text): array
    {
        $items = $unread = [];
        $printed = null;

        foreach (PdfText::wordLines($path) as $pageIndex => $lines) {
            foreach ($lines as $words) {
                $tokens = array_column($words, 'text');
                $line = implode(' ', $tokens);

                if (preg_match('/^Company Total:\s*(.*)$/', $line, $t)) {
                    $numbers = preg_split('/\s+/', trim($t[1]));
                    if (count($numbers) === count(self::TOTAL_COLUMNS)) {
                        $all = array_map([PdfText::class, 'number'], array_combine(self::TOTAL_COLUMNS, $numbers));
                        $printed = array_intersect_key($all, array_flip(self::CHECKED));
                    }

                    continue;
                }

                // A product row starts with the item code; its name runs up to the trade price.
                if (! preg_match('/^\d+$/', $tokens[0] ?? '') || count($tokens) < 3) {
                    continue;
                }

                $price = null;
                foreach ($tokens as $i => $token) {
                    if ($i > 1 && preg_match('/^\d[\d,]*\.\d{2}$/', $token)) {
                        $price = $i;
                        break;
                    }
                }

                $numbers = $price === null ? [] : array_slice($tokens, $price + 1);
                $allNumbers = $numbers !== [] && count(array_filter($numbers, fn ($n) => preg_match(self::NUM, $n))) === count($numbers);

                if ($price === null || count($numbers) !== count(self::COLUMNS) || ! $allNumbers) {
                    $unread[] = $line;

                    continue;
                }

                $row = array_map(fn ($n) => PdfText::number(rtrim($n, '%')), array_combine(self::COLUMNS, $numbers));

                // Total stock is opening plus receipts; closing is that, plus transfers in, less the net sale and its bonus.
                $total = $row['opening_units'] + $row['purchase_units'] + $row['purchase_bonus'];
                $closing = $total + $row['transfer_in'] - $row['transfer_out'] - $row['net_units'] - $row['net_bonus'];
                if (abs($total - $row['total_units']) > 0.01 || abs($closing - $row['closing_units']) > 0.01
                    || abs($row['sale_units'] - $row['return_units'] - $row['net_units']) > 0.01
                    || abs($row['sale_bonus'] - $row['return_bonus'] - $row['net_bonus']) > 0.01) {
                    $unread[] = $line.' (figures do not add up)';

                    continue;
                }

                $items[] = ['code' => $tokens[0], 'name' => implode(' ', array_slice($tokens, 1, $price - 1)), 'trade_price' => PdfText::number($tokens[$price])]
                    + $row
                    + ['page' => $pageIndex + 1, 'source' => mb_substr($line, 0, 500)];
            }
        }

        [$from, $to] = PdfImportReader::period($text);

        return [
            'distributor_in_file' => PdfImportReader::distributorName($text),
            'period_from' => $from,
            'period_to' => $to,
            'items' => $items,
            'printed' => $printed,
            'unread' => $unread,
        ];
    }
}
