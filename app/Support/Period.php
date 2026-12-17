<?php

namespace App\Support;

use App\Modules\Imports\Models\Import;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * The month every page works on. Taken from ?period=YYYY-MM, otherwise the latest month that has an
 * import, otherwise the current month. Always the first day of the month.
 */
final class Period
{
    private const COOKIE = 'working_period';

    /**
     * The working month: ?period=YYYY-MM when the page names one, which is then remembered in this
     * browser (a cookie for a year, also across sign-outs); else the month last chosen here; else the
     * latest month with a file (latest()).
     */
    public static function fromRequest(Request $request): CarbonImmutable
    {
        $value = $request->query('period');

        // Payroll has its own calendar. Even old ?period links must leave the working cookie alone.
        if ($request->routeIs('payroll.*')) {
            return self::valid($value) ? CarbonImmutable::createFromFormat('!Y-m', $value) : CarbonImmutable::today()->startOfMonth();
        }

        if (self::valid($value)) {
            if ($request->cookie(self::COOKIE) !== $value) {
                Cookie::queue(self::COOKIE, $value, 60 * 24 * 365);
            }

            return CarbonImmutable::createFromFormat('!Y-m', $value);
        }

        return self::remembered($request);
    }

    public static function remembered(Request $request): CarbonImmutable
    {
        $remembered = $request->cookie(self::COOKIE);
        if (self::valid($remembered)) {
            return CarbonImmutable::createFromFormat('!Y-m', $remembered);
        }

        return self::latest();
    }

    private static function valid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1;
    }

    public static function latest(): CarbonImmutable
    {
        // Several parts of one page ask for this (page, sidebar, filters); look it up once per request.
        $attributes = request()->attributes;
        if (! $attributes->has('period.latest')) {
            $attributes->set('period.latest', Import::query()->max('period'));
        }
        $latest = $attributes->get('period.latest');

        // Month-end work is for the month that just ended, so with no files yet the default is last month.
        return $latest ? CarbonImmutable::parse($latest)->startOfMonth() : CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();
    }

    /** Bindings for SQL range checks that work the same on MySQL, PostgreSQL and SQLite. */
    public static function start(CarbonImmutable $period): string
    {
        return $period->startOfMonth()->startOfDay()->toDateTimeString();
    }

    public static function end(CarbonImmutable $period): string
    {
        return $period->endOfMonth()->endOfDay()->toDateTimeString();
    }

    /**
     * The date a new invoice, payment or stock receipt starts on: today in the current month, otherwise
     * the last day of the working month (never a day still to come). The user can change it.
     */
    public static function defaultDay(CarbonImmutable $period): string
    {
        $today = CarbonImmutable::today();
        $last = $period->endOfMonth()->startOfDay();

        return ($last->lessThan($today) ? $last : $today)->toDateString();
    }
}
