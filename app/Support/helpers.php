<?php

/*
 * Number formatting used across the Blade views, one rule everywhere:
 *  - amounts are whole rupees with grouped thousands (fmt_num in tables, fmt_rs where a figure stands alone);
 *  - unit prices and rates always show two decimals (fmt_price), so rate × quantity adds up to the value;
 *  - "Rs" goes on figures standing alone (tiles, totals in sentences), not in table cells: there the
 *    column heading says "(Rs)".
 */

if (! function_exists('fmt_num')) {
    function fmt_num(float|int|string|null $value, int $decimals = 0): string
    {
        return number_format((float) $value, $decimals);
    }
}

if (! function_exists('fmt_rs')) {
    function fmt_rs(float|int|string|null $value, int $decimals = 0): string
    {
        $value = (float) $value;

        return ($value < 0 ? '-' : '').'Rs '.number_format(abs($value), $decimals);
    }
}

if (! function_exists('fmt_pct')) {
    function fmt_pct(float|int|string|null $value, int $decimals = 1): string
    {
        return rtrim(rtrim(number_format((float) $value, $decimals), '0'), '.').'%';
    }
}

if (! function_exists('period_url')) {
    /** The current URL with a different ?period, keeping every other filter. */
    function period_url(string $period): string
    {
        return request()->fullUrlWithQuery(['period' => $period, 'page' => null]);
    }
}

if (! function_exists('whatsapp_url')) {
    /** wa.me link with the text filled in. A Pakistani 03xx number becomes 923xx; no number lets the user pick a chat. */
    function whatsapp_url(?string $phone, string $text): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '92'.substr($digits, 1);
        }

        return 'https://wa.me/'.(strlen($digits) >= 10 ? $digits : '').'?text='.rawurlencode($text);
    }
}

if (! function_exists('possessive')) {
    /** "Friends Enterprises’" and "Irfan’s": the apostrophe without a second s after a final s. */
    function possessive(string $name): string
    {
        return $name.(str_ends_with(mb_strtolower($name), 's') ? '’' : '’s');
    }
}

if (! function_exists('fmt_price')) {
    /** A unit price or rate: always two decimals, e.g. 416.50. */
    function fmt_price(float|int|string|null $value): string
    {
        return number_format((float) $value, 2);
    }
}

if (! function_exists('amount_in_words')) {
    /**
     * An amount in words the way Pakistani invoices write it, in lakh and crore:
     * 2361094.50 → "Rupees twenty-three lakh sixty-one thousand ninety-four and fifty paisa only".
     */
    function amount_in_words(float|int|string|null $value): string
    {
        $value = round(abs((float) $value), 2);
        $rupees = (int) floor($value);
        $paisa = (int) round(($value - $rupees) * 100);
        $spell = new NumberFormatter('en_IN', NumberFormatter::SPELLOUT);
        $words = 'Rupees '.$spell->format($rupees).($paisa ? ' and '.$spell->format($paisa).' paisa' : '').' only';

        return ucfirst($words);
    }
}

/** Preserve the spelling on file. Only format all-caps names from distributor lists. */
function imported_name(string $name): string
{
    return mb_strtoupper($name) === $name ? mb_convert_case($name, MB_CASE_TITLE, 'UTF-8') : $name;
}

if (! function_exists('fmt_timestamp')) {
    /** Stored record time in the portal timezone. Legacy rows may have no timestamp. */
    function fmt_timestamp(DateTimeInterface|string|null $value): string
    {
        return $value ? \Carbon\CarbonImmutable::parse($value)->setTimezone(config('app.timezone'))->format('d-m-Y g:i A') : '—';
    }
}
