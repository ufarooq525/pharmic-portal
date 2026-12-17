<?php

namespace App\Modules\Offline\Repositories;

use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Http\Requests\IssueInvoiceRequest;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Repositories\ProductRepRepository;
use App\Modules\Ledger\Http\Requests\StorePaymentRequest;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Repositories\AllocationRepository;
use App\Modules\Ledger\Support\PaymentSplit;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Company;
use Illuminate\Support\Facades\DB;

class DraftReview
{
    public function __construct(private readonly InvoiceRepository $invoices, private readonly ProductRepRepository $reps, private readonly AllocationRepository $allocations) {}

    /** Include private pricing inputs in the signature only. Never return costs or payroll fields. */
    public function invoice(IssueInvoiceRequest $request): array
    {
        $account = $request->account() ?? abort(403);
        $date = $request->invoiceDate();
        MonthLock::assertOpen($date, 'its invoices');
        $details = $request->details();
        $ids = array_unique(array_column($request->lines(), 'product_id'));
        $active = Product::whereIn('id', $ids)->where('is_active', true)->orderBy('id')->lockForUpdate()->pluck('id');
        abort_if(count($ids) !== $active->count(), 422, 'A product is no longer active. Edit the draft.');
        $lines = $this->invoices->price($request->lines(), $date, InvoiceKind::Invoice, $details['discount_percent']);
        [, $lines] = $this->reps->invoice($account, $date, $lines, $details);
        $names = $this->reps->names($lines);
        $stock = DB::table('stock_movements')->whereIn('product_id', $ids)->where('moved_on', '<', $date->addDay()->toDateString())
            ->groupBy('product_id')->selectRaw('product_id,SUM(units) as available')->pluck('available', 'product_id');
        $warnings = [];
        $items = [];
        foreach ($lines as $line) {
            $id = $line['product_id'];
            $stock[$id] = (float) ($stock[$id] ?? 0) - $line['units'] - $line['bonus'];
            if ($stock[$id] < 0) {
                $warnings[$id] = $line['product_name'].' exceeds recorded stock on the invoice date.';
            }
            $items[] = $line['product_name'].' · '.fmt_num($line['units'], 2).' × '.fmt_rs($line['rate'], 2).' + '.fmt_num($line['bonus'], 2).' bonus · '.($names[$line['credited_rep_id']] ?? 'No medical rep').' · '.fmt_rs($line['total'], 2);
        }
        $totals = $this->invoices->totals($lines);
        $items[] = 'Discount '.fmt_rs($totals['discount_amount'], 2).' · Sales tax '.fmt_rs($totals['sales_tax'], 2).' · WHT '.fmt_rs($totals['withholding_tax'], 2);
        if ($details['warranty']) {
            $items[] = 'Warranty · '.Company::get()->warrantyText;
        }

        return [['account' => $account->name(), 'date' => $date->toDateString(), 'amount' => $totals['total'], 'items' => $items, 'warnings' => array_values($warnings)], [$lines, $stock]];
    }

    public function payment(StorePaymentRequest $request): array
    {
        $account = $request->account() ?? abort(403);
        $data = $request->payment();
        $date = $data['paid_on'];
        MonthLock::assertOpen($date, 'its payments');
        $this->allocations->lockAccount($account);
        $open = $this->allocations->invoices($account, $date, true);
        $similar = $account->payments(Payment::query())->where('type', 'payment')->whereDate('paid_on', $date)->where('amount', $data['amount'])->count();
        $remaining = PaymentSplit::paisa($data['amount']);
        $collector = DB::table('users')->where('is_active', true)->where('id', $data['collected_by'] ?? null)->value('name');
        abort_unless($collector, 422, 'Choose an active collector.');
        $items = [ucfirst($data['method']).' · Collected by '.$collector];
        if ($request->input('allocation') !== 'account') {
            foreach ($open as $invoice) {
                $apply = min($invoice['due'], $remaining);
                if ($apply <= 0) {
                    continue;
                }
                $remaining -= $apply;
                $items[] = $invoice['number'].' · '.fmt_rs($apply / 100, 2);
                if (! $remaining) {
                    break;
                }
            }
        }
        if ($remaining) {
            $items[] = 'On account · '.fmt_rs($remaining / 100, 2);
        }
        $warnings = $similar ? ['A payment for the same amount and date already exists. Check the ledger before posting.'] : [];

        return [['account' => $account->name(), 'date' => $date, 'amount' => $data['amount'], 'items' => $items, 'warnings' => $warnings], [$open, $similar]];
    }
}
