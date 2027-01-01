<?php

namespace App\Modules\Sales\Support;

use App\Modules\Sales\Exceptions\MonthClosedException;
use App\Modules\Sales\Models\ClosedMonth;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\QueryException;

/**
 * The one place that knows which months are closed. Every action that changes a month's figures
 * calls assertOpen() with the date it would change, so a new screen cannot forget the lock.
 */
class MonthLock
{
    /** @var array<string, ?ClosedMonth>|null closed months by "Y-m", loaded once per request */
    private static ?array $closed = null;

    public static function isClosed(DateTimeInterface|string $date): bool
    {
        return self::find($date) !== null;
    }

    public static function find(DateTimeInterface|string $date): ?ClosedMonth
    {
        return self::closed()[CarbonImmutable::parse($date)->format('Y-m')] ?? null;
    }

    /**
     * @param  string  $what  what would change, for the message: "the payroll", "this payment"
     *
     * @throws MonthClosedException
     */
    public static function assertOpen(DateTimeInterface|string $date, string $what = 'this'): void
    {
        $month = CarbonImmutable::parse($date);
        if (self::isClosed($month)) {
            throw new MonthClosedException("{$month->format('F Y')} is closed, so {$what} can’t be changed. Someone allowed to close months can reopen it on the dashboard.");
        }
    }

    public static function openingsLocked(): bool
    {
        return collect(self::closed())->keys()->contains(fn ($month) => $month >= '2000-01');
    }

    /** Refuses a change that reaches every month from $date on (e.g. starting stock) when any of them is closed. */
    public static function assertOpenFrom(DateTimeInterface|string $date, string $what = 'this'): void
    {
        $from = CarbonImmutable::parse($date)->format('Y-m');
        $hit = collect(self::closed())->keys()->filter(fn ($m) => $m >= $from)->sort()->first();
        if ($hit !== null) {
            self::assertOpen($hit.'-01', $what);
        }
    }

    /** Called after closing or reopening, so the same request sees the change. */
    public static function forget(): void
    {
        self::$closed = null;
    }

    /** @return list<string> the closed months, as Y-m */
    public static function closedMonths(): array
    {
        return array_keys(self::closed());
    }

    /** @return array<string, ClosedMonth> */
    private static function closed(): array
    {
        try {
            return self::$closed ??= ClosedMonth::with('closedBy:id,name')->get()->keyBy(fn (ClosedMonth $m) => $m->period->format('Y-m'))->all();
        } catch (QueryException $e) {
            // Right after an update, before "php artisan migrate" has made the table: nothing is closed yet.
            report($e);

            return self::$closed = [];
        }
    }
}
