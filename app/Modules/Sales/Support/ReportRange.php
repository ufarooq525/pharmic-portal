<?php

namespace App\Modules\Sales\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The dates a report covers. One of the choices (this month, last month, this quarter, this year,
 * the financial year July–June), all counted from the working month, or any from–to range.
 */
final class ReportRange
{
    public const PRESETS = [
        'month' => 'This month', 'last' => 'Last month', 'quarter' => 'This quarter',
        'ytd' => 'Calendar YTD (Jan)', 'fytd' => 'Financial YTD (Jul)',
        'year' => 'This year', 'fy' => 'Financial year (Jul–Jun)', 'custom' => 'Custom dates',
    ];

    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $preset,
    ) {}

    public static function fromRequest(Request $request, CarbonImmutable $workingMonth): self
    {
        $preset = (string) $request->query('range', 'month');
        $m = $workingMonth->startOfMonth();

        if ($preset === 'custom') {
            $from = self::date($request->query('from'));
            $to = self::date($request->query('to'));
            if ($from && $to) {
                return $from->lessThanOrEqualTo($to) ? new self($from, $to, 'custom') : new self($to, $from, 'custom');
            }
            $preset = 'month';
        }

        // Financial year: July to June, the one the working month falls in.
        $fyStart = $m->month >= 7 ? $m->setDate($m->year, 7, 1) : $m->setDate($m->year - 1, 7, 1);

        $cutoff = $m->isCurrentMonth() ? CarbonImmutable::today() : $m->endOfMonth()->startOfDay();

        return match ($preset) {
            'ytd' => new self($m->startOfYear(), $cutoff, 'ytd'),
            'fytd' => new self($fyStart, $cutoff, 'fytd'),
            'last' => new self($m->subMonth(), $m->subMonth()->endOfMonth()->startOfDay(), 'last'),
            'quarter' => new self($m->firstOfQuarter(), $m->lastOfQuarter()->startOfDay(), 'quarter'),
            'year' => new self($m->startOfYear(), $m->endOfYear()->startOfDay(), 'year'),
            'fy' => new self($fyStart, $fyStart->addYear()->subDay(), 'fy'),
            default => new self($m, $m->endOfMonth()->startOfDay(), 'month'),
        };
    }

    /** "September 2026", "Jul–Sep 2026", "2026", "Jul 2026 – Jun 2027" or "1 Sep – 15 Sep 2026". */
    public function label(): string
    {
        if (in_array($this->preset, ['ytd', 'fytd'], true)) {
            return ($this->preset === 'ytd' ? 'Calendar YTD' : 'Financial YTD').' · '.$this->from->format('d-m-Y').' – '.$this->to->format('d-m-Y');
        }
        $wholeMonths = $this->from->day === 1 && $this->to->isSameDay($this->to->endOfMonth());
        if ($wholeMonths && $this->from->isSameMonth($this->to)) {
            return $this->from->format('F Y');
        }
        if ($wholeMonths) {
            return $this->from->year === $this->to->year
                ? ($this->from->month === 1 && $this->to->month === 12 ? (string) $this->from->year : $this->from->format('M').'–'.$this->to->format('M Y'))
                : $this->from->format('M Y').' – '.$this->to->format('M Y');
        }

        return $this->from->format('j M').($this->from->year !== $this->to->year ? $this->from->format(' Y') : '').' – '.$this->to->format('j M Y');
    }

    /** For file names: 2026-09, 2026-Q3, 2026, FY2026-27 or 2026-09-01_2026-09-15. */
    public function slug(): string
    {
        return match ($this->preset) {
            'ytd','fytd' => $this->preset.'-'.$this->from->toDateString().'_'.$this->to->toDateString(),
            'month', 'last' => $this->from->format('Y-m'),
            'quarter' => $this->from->format('Y').'-Q'.$this->from->quarter,
            'year' => $this->from->format('Y'),
            'fy' => 'FY'.$this->from->format('Y').'-'.$this->to->format('y'),
            default => $this->from->toDateString().'_'.$this->to->toDateString(),
        };
    }

    /** The query values that reproduce this range in a link. */
    public function query(): array
    {
        return $this->preset === 'custom' ? ['range' => 'custom', 'from' => $this->from->toDateString(), 'to' => $this->to->toDateString()]
            : ($this->preset === 'month' ? [] : ['range' => $this->preset]);
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
