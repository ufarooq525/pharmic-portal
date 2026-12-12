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
            ->when($filters['rep'] ?? null, fn ($q, $id) => $q->where('i.medical_rep_id', $id));
    }
}
