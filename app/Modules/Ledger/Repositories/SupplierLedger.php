<?php

namespace App\Modules\Ledger\Repositories;

use App\Modules\Ledger\Models\SupplierAccount;
use App\Modules\Ledger\Support\PurchaseAmount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A posted stock movement is the purchase. No duplicate financial rows to reverse. */
class SupplierLedger
{
    public function statement(SupplierAccount $supplier, string $from, string $to): array
    {
        $purchases = DB::table('stock_receipts as r')
            ->join('stock_movements as m', 'r.id', '=', 'm.receipt_id')
            ->join('products as p', 'p.id', '=', 'm.product_id')
            ->where('r.supplier_account_id', $supplier->id)->where('r.status', 'posted')
            ->where('m.type', 'purchase')->whereDate('r.received_on', '<=', $to)
            ->selectRaw('r.received_on as day, 1 as kind, m.id, p.name as particular, r.reference, r.id as receipt, m.units, m.unit_cost as rate, 0 as payment, r.created_at');
        $payments = DB::table('supplier_payments')->where('supplier_account_id', $supplier->id)
            ->whereDate('paid_on', '<=', $to)
            ->selectRaw("paid_on as day, 2 as kind, id, 'Payment' as particular, reference, null as receipt, null as units, null as rate, amount as payment, created_at");
        $balance = 0;
        $rows = [];
        $order = [];
        $paymentRows = [];
        $debit = $credit = 0;
        if ($supplier->opening_on && $supplier->opening_on->toDateString() <= $to) {
            $balance = (int) round((float) $supplier->opening_balance * 100);
        }
        $opening = $balance;
        foreach ($purchases->unionAll($payments)->orderBy('day')->orderBy('kind')->orderBy('id')->cursor() as $r) {
            $date = substr($r->day, 0, 10);
            // Quantities and rates are stored to two places. Round each purchase once to paisa.
            $dr = $r->receipt ? PurchaseAmount::paisa($r->units, $r->rate) : 0;
            $cr = (int) round($r->payment * 100);
            $balance += $dr - $cr;
            if ($date < $from) {
                $opening = $balance;

                continue;
            }
            $debit += $dr;
            $credit += $cr;
            $rows[] = [
                CarbonImmutable::parse($date)->format('d-m-Y'), $r->particular,
                $r->reference ?: ($r->receipt ? 'Receipt #'.$r->receipt : 'Payment #'.$r->id),
                $r->units, $r->rate !== null ? number_format($r->rate, 2, '.', '') : '',
                $r->receipt ? self::money($dr) : '', $cr ? self::money($cr) : '',
                self::money($balance), fmt_timestamp($r->created_at),
            ];
            if (! $r->receipt) {
                $paymentRows[count($rows) - 1] = ['id' => $r->id, 'paid_on' => $date, 'amount' => (float) $r->payment, 'reference' => $r->reference];
            }
            // Same order as the statement, so rows from several suppliers interleave by date.
            $order[] = sprintf('%s|%d|%s|%010d', $date, $r->kind, $r->created_at, $r->id);
        }
        $headings = ['Date', 'Particular', 'Reference', 'Quantity', 'Rate', 'Debit', 'Credit', 'Balance', 'Created'];
        $paisa = ['opening' => $opening, 'debit' => $debit, 'credit' => $credit, 'closing' => $balance];
        $opening = self::money($opening);
        $debit = self::money($debit);
        $credit = self::money($credit);
        $closing = self::money($balance);

        return compact('rows', 'opening', 'debit', 'credit', 'closing', 'headings', 'paisa', 'order') + ['payments' => $paymentRows];
    }

    /**
     * Every supplier's statement for the same dates: one summary line each, and all their deliveries and
     * payments in date order with the supplier named. Each figure is the one on that supplier's own statement.
     *
     * @param  Collection<int, SupplierAccount>  $suppliers
     */
    public function combined(Collection $suppliers, string $from, string $to): array
    {
        $totals = ['opening' => 0, 'debit' => 0, 'credit' => 0, 'closing' => 0];
        $summary = [];
        $lines = [];
        foreach ($suppliers as $supplier) {
            $statement = $this->statement($supplier, $from, $to);
            $summary[] = ['supplier' => $supplier] + array_map(self::money(...), $statement['paisa']);
            foreach ($statement['rows'] as $i => $row) {
                $lines[] = [$statement['order'][$i], [$supplier->name, ...$row]];
            }
            foreach ($totals as $key => $value) {
                $totals[$key] = $value + $statement['paisa'][$key];
            }
        }
        usort($lines, fn ($a, $b) => strcmp($a[0], $b[0]));
        $headings = ['Supplier', 'Date', 'Particular', 'Reference', 'Quantity', 'Rate', 'Debit', 'Credit', 'Supplier balance', 'Created'];

        return [
            'summary' => $summary,
            'rows' => array_column($lines, 1),
            'headings' => $headings,
            'opening' => self::money($totals['opening']),
            'debit' => self::money($totals['debit']),
            'credit' => self::money($totals['credit']),
            'closing' => self::money($totals['closing']),
        ];
    }

    /**
     * Every supplier's balance at the end of a date, in paisa, keyed by supplier id: the same figure as the
     * closing balance on its statement. Positive = we owe them; negative = we paid in advance.
     *
     * @param  Collection<int, SupplierAccount>  $suppliers
     * @return array<int, int>
     */
    public function balances(Collection $suppliers, string $to): array
    {
        $balances = $suppliers->mapWithKeys(fn (SupplierAccount $s) => [$s->id => $s->opening_on && $s->opening_on->toDateString() <= $to
            ? (int) round((float) $s->opening_balance * 100) : 0])->all();

        // Each delivery line is rounded to paisa once, as on the statement.
        DB::table('stock_receipts as r')->join('stock_movements as m', 'r.id', '=', 'm.receipt_id')
            ->whereIn('r.supplier_account_id', array_keys($balances))->where('r.status', 'posted')
            ->where('m.type', 'purchase')->whereDate('r.received_on', '<=', $to)
            ->select('r.supplier_account_id', 'm.units', 'm.unit_cost')->cursor()
            ->each(function ($m) use (&$balances) {
                $balances[$m->supplier_account_id] += PurchaseAmount::paisa($m->units, $m->unit_cost);
            });
        DB::table('supplier_payments')->whereIn('supplier_account_id', array_keys($balances))->whereDate('paid_on', '<=', $to)
            ->select('supplier_account_id', 'amount')->cursor()
            ->each(function ($p) use (&$balances) {
                $balances[$p->supplier_account_id] -= (int) round($p->amount * 100);
            });

        return $balances;
    }

    public static function money(int $paisa): string
    {
        $amount = number_format(abs($paisa) / 100, 2);

        return $paisa < 0 ? '('.$amount.')' : $amount;
    }
}
