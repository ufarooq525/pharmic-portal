<?php

namespace App\Modules\Sales\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Exceptions\MonthClosedException;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Corrects a product from its Inventory row: its name and code, and the month's stock figures. Each figure is sent
 * with the value the row showed (`*_was`), and only a changed one is saved, as a dated, logged stock movement:
 * - Opening: in the starting month (or with no starting stock yet) it changes the starting stock; later it is an
 *   "Opening correction" adjustment on the previous month's last day (that month's closing, so it must be open).
 * - In / Out: an "In correction" / "Out correction" adjustment for the difference, on the count day.
 * - Closing: a physical count; the difference to the closing worked out after the other changes is a "Stock count".
 * The count day is the month's last day, or today in the current month. A plain `opening` without `opening_was`
 * sets the starting stock itself.
 *
 * A closed month is locked, except for the Owner with a reason (owner decision, 1 Jan 2027): the change is saved
 * without reopening the month, the reason goes on the stock movement's note, and the activity log records it
 * as a change to a closed month with the old and new figures.
 */
class CorrectProduct extends Action
{
    /** The Owner's reason for changing a closed month, when given; null for everyone else. */
    private ?string $closedReason = null;

    /** @var array<string, true> closed months this save changed (Y-m) */
    private array $closedTouched = [];

    /** @param array{name?: string, code?: string, opening?: float, opening_was?: float, in?: float, in_was?: float, out?: float, out_was?: float, closing?: float, closing_was?: float} $data */
    public function handle(Product $product, array $data, CarbonImmutable $period, ?User $by = null): void
    {
        $changes = [];
        $reason = trim((string) ($data['closed_reason'] ?? ''));
        $this->closedReason = $by?->isOwner() && $reason !== '' ? $reason : null;
        $this->closedTouched = [];
        $ownerNeedsReason = (bool) $by?->isOwner() && $reason === '';

        $this->transaction(function () use ($product, $data, $period, &$changes, $ownerNeedsReason) {
            $guard = fn ($day, string $what) => $this->guardFrom($day, $what, $ownerNeedsReason);
            $details = array_intersect_key($data, array_flip(['name', 'code']));
            foreach ($details as $field => $value) {
                if ((string) $product->{$field} !== (string) $value) {
                    $changes[] = "{$field} “{$product->{$field}}” → “{$value}”";
                }
            }
            $product->update($details);

            $changed = fn (string $field) => array_key_exists($field, $data) && array_key_exists($field.'_was', $data)
                && abs((float) $data[$field] - (float) $data[$field.'_was']) > 0.001;
            $delta = fn (string $field) => round((float) $data[$field] - (float) $data[$field.'_was'], 2);

            // This month's opening: the starting stock in its own month, otherwise last month's closing.
            if ($changed('opening')) {
                $start = $period->startOfMonth();
                $starting = StockMovement::where('product_id', $product->id)->where('type', StockMovementType::Opening)->orderBy('id')->first();
                if (! $starting || ($starting->moved_on->gte($start) && $starting->moved_on->lte($start->endOfMonth()))) {
                    $data['opening'] = (float) ($starting->units ?? 0) + $delta('opening');
                    unset($data['opening_was']);
                } else {
                    $day = $start->subDay();
                    $closed = $guard($day, 'the opening stock (it is '.$day->format('F Y').'’s closing; reopen that month, or enter a count in Closing)');
                    $changes[] = 'opening '.fmt_num($data['opening_was']).' → '.fmt_num($data['opening']).' (correction on '.$day->format('j M Y').')';
                    $this->adjust($product, $day, $this->note('Opening correction', $closed), $delta('opening'));
                }
            }

            if (array_key_exists('opening', $data) && ! array_key_exists('opening_was', $data)) {
                // Starting stock flows into every month after it, so no closed month may follow it.
                $guard(StockMovement::where('product_id', $product->id)->where('type', StockMovementType::Opening)->min('moved_on') ?? $period, 'the starting stock');
                // The first opening entry: the same one the Inventory row shows.
                $opening = StockMovement::where('product_id', $product->id)->where('type', StockMovementType::Opening)->orderBy('id')->first();
                $was = (float) ($opening->units ?? 0);

                if (! $opening) {
                    // A product with no starting stock yet starts on the same day as the others (else this month).
                    $day = StockMovement::where('type', StockMovementType::Opening)->min('moved_on') ?? $period->startOfMonth()->toDateString();
                    $opening = new StockMovement(['product_id' => $product->id, 'type' => StockMovementType::Opening, 'moved_on' => $day, 'note' => 'Starting stock']);
                }

                if (abs($was - (float) $data['opening']) > 0.001 || ! $opening->exists) {
                    $opening->units = (float) $data['opening'];
                    $opening->save();
                    $changes[] = 'starting stock '.fmt_num($was).' → '.fmt_num($data['opening']).' (from '.CarbonImmutable::parse($opening->moved_on)->format('j M Y').')';
                }
            }

            foreach (['in' => ['In correction', 1], 'out' => ['Out correction', -1]] as $field => [$note, $sign]) {
                if ($changed($field)) {
                    $day = $this->countDay($period);
                    $closed = $guard($day, 'the stock correction');
                    $this->adjust($product, $day, $this->note($note, $closed), $sign * $delta($field));
                    $changes[] = $field.' '.fmt_num($data[$field.'_was']).' → '.fmt_num($data[$field]).' (correction on '.$day->format('j M Y').')';
                }
            }

            // Only a count the user changed: the row also sends the closing it showed, unchanged. Last, so it wins.
            if ($changed('closing')) {
                $changes[] = $this->count($product, (float) $data['closing'], $period, $guard);
            }
        });

        if ($changes && $this->closedTouched) {
            $months = collect(array_keys($this->closedTouched))->sort()->map(fn ($m) => CarbonImmutable::parse($m.'-01')->format('F Y'))->join(', ');
            $this->log('Changed closed month stock', $product->name.': '.implode('; ', $changes)." — {$months} closed; reason: {$this->closedReason}");
        } elseif ($changes) {
            $this->log('Corrected product', $product->name.': '.implode('; ', $changes));
        }
    }

    /**
     * Refuses a change reaching a closed month (from $day on), unless the Owner gave a reason: then it is allowed and
     * remembered for the log. Returns whether a closed month was changed.
     */
    private function guardFrom(DateTimeInterface|string $day, string $what, bool $ownerNeedsReason): bool
    {
        $from = CarbonImmutable::parse($day)->format('Y-m');
        $closed = collect(MonthLock::closedMonths())->filter(fn ($m) => $m >= $from)->sort()->values();
        if ($closed->isEmpty()) {
            return false;
        }
        if ($this->closedReason === null) {
            if ($ownerNeedsReason) {
                throw new MonthClosedException(CarbonImmutable::parse($closed->first().'-01')->format('F Y').' is closed: give a reason for the change to save it without reopening the month.');
            }
            MonthLock::assertOpenFrom($day, $what);
        }
        foreach ($closed as $month) {
            $this->closedTouched[$month] = true;
        }

        return true;
    }

    /** The movement's note; a change to a closed month carries the Owner's reason. */
    private function note(string $note, bool $closed): string
    {
        return $closed ? mb_substr($note.' · after closing: '.$this->closedReason, 0, 255) : $note;
    }

    /** The month's last day, or today in the current month. */
    private function countDay(CarbonImmutable $period): CarbonImmutable
    {
        return $period->endOfMonth()->startOfDay()->min(CarbonImmutable::today());
    }

    /** Adds to the product's adjustment with this note on this day (one per day and kind); removes it at zero. */
    private function adjust(Product $product, CarbonImmutable $day, string $note, float $units): void
    {
        $adjustment = StockMovement::where('product_id', $product->id)->where('type', StockMovementType::Adjustment)
            ->whereDate('moved_on', $day->toDateString())->where('note', $note)->first()
            ?? new StockMovement(['product_id' => $product->id, 'type' => StockMovementType::Adjustment, 'moved_on' => $day->toDateString(), 'note' => $note, 'units' => 0]);
        $adjustment->units = round((float) $adjustment->units + $units, 2);
        abs((float) $adjustment->units) < 0.001 ? ($adjustment->exists && $adjustment->delete()) : $adjustment->save();
    }

    /** Records the difference between the counted and worked-out closing on the month's last day (today in this month). */
    private function count(Product $product, float $counted, CarbonImmutable $period, \Closure $guard): string
    {
        $day = $this->countDay($period)->toDateString();
        // The count flows into every later month, so none of them may be closed (unless the Owner gives a reason).
        $closed = $guard($day, 'the stock count');
        $closing = (float) StockMovement::where('product_id', $product->id)->whereDate('moved_on', '<=', $day)->sum('units');
        $difference = round($counted - $closing, 2);
        if ($difference == 0) {
            return 'stock count '.fmt_num($counted).' on '.CarbonImmutable::parse($day)->format('j M Y').' matches';
        }

        // A second count on the same day replaces the first one's adjustment instead of adding another.
        $this->adjust($product, CarbonImmutable::parse($day), $this->note('Stock count', $closed), $difference);

        return 'stock count on '.CarbonImmutable::parse($day)->format('j M Y').': closing '.fmt_num($closing).' → '.fmt_num($counted)
            .' ('.($difference > 0 ? '+' : '').fmt_num($difference).')';
    }
}
