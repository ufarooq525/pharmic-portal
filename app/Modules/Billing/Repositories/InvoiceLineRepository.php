<?php

namespace App\Modules\Billing\Repositories;

use App\Modules\Billing\Enums\InvoiceKind;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The company's own sales: the lines of a month's invoices, return invoices and credit notes (returns
 * and cancellations are negative, so they net off). Transfers out are left out: nothing was sold.
 * Sales, bonus, tax and incentive figures are built on this; distributors' files only verify them.
 *
 * Aliases: il = invoice_lines, i = invoices.
 */
class InvoiceLineRepository
{
    // Preserve legacy reporting. Unassigned new lines have a price but earn no one an incentive.
    public const EARNED = 'CASE WHEN il.rep_source IS NOT NULL AND il.credited_rep_id IS NULL THEN 0 ELSE il.incentive END';

    // Documents issued before per-line credit keep their original invoice rep.
    public const REP = '(CASE WHEN il.rep_source IS NULL THEN i.medical_rep_id ELSE il.credited_rep_id END)';

    /**
     * @param  array{scope?: ?list<int>, distributor?: ?int, product?: ?int, rep?: ?int}  $filters
     */
    public function sold(CarbonImmutable $from, ?CarbonImmutable $to = null, array $filters = []): Builder
    {
        $to ??= $from;

        return DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->whereBetween('i.period', [Period::start($from), Period::end($to)])
            ->where('i.kind', '!=', InvoiceKind::TransferOut->value)
            ->when($filters['scope'] ?? null, fn ($q, $ids) => $q->whereIn('i.distributor_id', $ids))
            ->when($filters['distributor'] ?? null, fn ($q, $id) => $q->where('i.distributor_id', $id))
            ->when($filters['product'] ?? null, fn ($q, $id) => $q->where('il.product_id', $id))
            ->when($filters['rep'] ?? null, fn ($q, $id) => $q->whereRaw(self::REP.' = ?', [$id]));
    }

    /**
     * Invoice lines dated between two days (the invoice date; its month when an old invoice has none),
     * transfers out excluded. Filters: account ("d:12" a distributor, "c:7" a direct customer),
     * product, rep, and scope (the distributors a user may see).
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to, array $filters = []): Builder
    {
        return DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->whereRaw('COALESCE(i.issued_on, i.period) >= ? AND COALESCE(i.issued_on, i.period) < ?', [$from->toDateString(), $to->addDay()->toDateString()])
            // Stock-only credit notes, like the transfers they cancel, have no billing account.
            ->whereNotNull('i.distributor_id')
            ->where('i.kind', '!=', InvoiceKind::TransferOut->value)
            ->when(isset($filters['scope']), fn ($q) => $q->whereIn('i.distributor_id', $filters['scope']))
            ->when($filters['account'] ?? null, fn ($q, $key) => self::forAccount($q, $key))
            ->when($filters['product'] ?? null, fn ($q, $id) => $q->where('il.product_id', $id))
            ->when($filters['rep'] ?? null, fn ($q, $id) => $q->whereRaw(self::REP.' = ?', [$id]));
    }

    /** "c:7": that direct customer's invoices; "d:12": the distributor's own (not its direct customers'). */
    public static function forAccount(Builder $q, string $key, string $alias = 'i'): Builder
    {
        [$kind, $id] = array_pad(explode(':', $key, 2), 2, 0);

        return $kind === 'c'
            ? $q->where("$alias.customer_id", (int) $id)
            : $q->where("$alias.distributor_id", (int) $id)->whereNull("$alias.customer_id");
    }
}
