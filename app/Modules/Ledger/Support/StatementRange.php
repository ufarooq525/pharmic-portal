<?php

namespace App\Modules\Ledger\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The dates a ledger statement covers: one of the Period choices (this month, last month, this year,
 * all relative to the working month) or any from–to range the user picks, down to a single day. The statement opens with the balance on the "from" date
 * and closes with the balance at the end of the "to" date.
 */
final class StatementRange
{
    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?int $year,
    ) {}

    public static function between(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return new self($from->startOfDay(), $to->startOfDay(), null);
    }

    public static function year(int $year): self
    {
        $start = CarbonImmutable::create($year);

        return new self($start->startOfYear(), $start->endOfYear()->startOfDay(), $year);
    }

    /** A whole calendar month, e.g. the working month. */
    public static function month(CarbonImmutable $month): self
    {
        return new self($month->startOfMonth()->startOfDay(), $month->endOfMonth()->startOfDay(), null);
    }

    /** A from–to range from the query string (?from=2026-12-01&to=2026-12-15); null when absent or invalid. */
    public static function fromRequest(Request $request): ?self
    {
        $from = self::date($request->query('from'));
        $to = self::date($request->query('to')) ?? $from;
        if (! $from || ! $to) {
            return null;
        }
        [$from, $to] = $from->greaterThan($to) ? [$to, $from] : [$from, $to];

        return new self($from, $to, null);
    }

    public function isYear(): bool
    {
        return $this->year !== null;
    }

    public function isSingleDay(): bool
    {
        return $this->from->equalTo($this->to);
    }

    /** "2026", "November 2026", "11 Dec 2026", or "1 Dec – 15 Dec 2026". */
    public function label(): string
    {
        if ($this->isYear()) {
            return (string) $this->year;
        }
        if ($this->from->day === 1 && $this->to->equalTo($this->from->endOfMonth()->startOfDay())) {
            return $this->from->format('F Y');
        }
        if ($this->isSingleDay()) {
            return $this->from->format('j M Y');
        }

        return $this->from->format($this->from->year === $this->to->year ? 'j M' : 'j M Y').' – '.$this->to->format('j M Y');
    }

    /** For file names: "2026" or "2026-12-01-to-2026-12-15". */
    public function slug(): string
    {
        return $this->isYear() ? (string) $this->year : $this->from->toDateString().($this->isSingleDay() ? '' : '-to-'.$this->to->toDateString());
    }

    /** @return array<string, string|int> query parameters that reopen this range */
    public function query(): array
    {
        return $this->isYear() ? ['year' => $this->year] : ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()];
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $date && $date->year >= 2000 && $date->year <= 2100 ? $date : null;
    }
}
