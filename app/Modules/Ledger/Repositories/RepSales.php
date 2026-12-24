<?php

namespace App\Modules\Ledger\Repositories;

use App\Modules\Payroll\Repositories\PackPreviewRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One medical rep's sales for the statement dates, from the same lines as Rep performance:
 * direct invoices (which carry a balance) and confirmed distributor customer-wise files (which never do).
 * Sales are at trade price less discount, before tax. Read only: nothing here touches the ledger.
 */
class RepSales
{
    public function __construct(private readonly PackPreviewRepository $packs, private readonly AllocationRepository $allocations) {}

    public function for(int $rep, CarbonImmutable $from, CarbonImmutable $to, ?array $scope): array
    {
        $lines = $this->packs->lines($from->startOfMonth(), $to, $scope, $rep)->where('rep_id', $rep);
        [$direct, $files] = $lines->partition(fn ($r) => $r['source'] === 'Direct');
        $direct = $direct->filter(fn ($r) => $r['date'] === null || ($r['date'] >= $from->toDateString() && $r['date'] <= $to->toDateString()));
        // A file covers a whole month and cannot be split by day: count only months wholly inside the dates.
        $whole = fn (string $month) => $month.'-01' >= $from->toDateString() && CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString() <= $to->toDateString();
        $partial = $files->reject(fn ($r) => $whole($r['month']))->pluck('month')->unique()->sort()->values();
        $files = $files->filter(fn ($r) => $whole($r['month']));

        $collected = (int) (clone $this->allocations->active($to->toDateString()))
            ->where('a.applied_on', '>=', $from->toDateString())->where('a.medical_rep_id', $rep)->sum('a.paisa');

        return [
            'direct' => self::net($direct),
            'distributor' => self::net($files),
            'total' => round(self::net($direct) + self::net($files), 2),
            'collected' => round($collected / 100, 2),
            'customers' => $files->groupBy('customer_id')->map(fn (Collection $rows) => [
                'customer' => $rows->first()['customer'], 'distributor' => $rows->first()['distributor'],
                'units' => $rows->sum('units'), 'net' => self::net($rows),
            ])->sortByDesc('net')->values(),
            'partial' => $partial->map(fn ($m) => CarbonImmutable::parse($m.'-01')->format('M Y'))->all(),
        ];
    }

    /** The summary and distributor customers, as rows above the statement in the download (amounts in the Rep share column). */
    public function exportRows(array $sales, int $duePaisa): array
    {
        $row = fn ($label, $amount, $note = '') => [$label, '', $note, fmt_num($amount, 2), '', '', '', ''];
        $rows = [
            $row('Direct sales', $sales['direct'], 'Invoices at trade price less discount'),
            $row('Distributor sales', $sales['distributor'], 'Confirmed customer-wise files, no balance'),
            $row('Total sales', $sales['total'], 'Direct + distributor'),
            $row('Collected', $sales['collected'], 'Receipts matched to this rep, with tax'),
            $row('Still due', $duePaisa / 100, 'Unpaid direct invoices, with tax'),
        ];
        foreach ($sales['customers'] as $c) {
            $rows[] = [$c['customer'], '', 'Distributor file · '.$c['distributor'], fmt_num($c['net'], 2), '', '', '', ''];
        }

        return $rows;
    }

    private static function net(Collection $rows): float
    {
        return round($rows->sum('gross') - $rows->sum('discount'), 2);
    }
}
