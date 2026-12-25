<?php

namespace App\Modules\Sales\Actions;

use App\Models\User;
use App\Modules\Ledger\Actions\CreateSupplier;
use App\Modules\Ledger\Models\SupplierAccount;
use App\Modules\Ledger\Support\PurchaseAmount;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Enums\StockReceiptStatus;
use App\Modules\Sales\Models\StockReceipt;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Posts a stock delivery: one receipt and a "purchase" movement per product. */
class PostStockReceipt extends Action
{
    /**
     * @param  list<array{product_id: int, units: float, unit_cost: ?float, batch_number?: ?string, expiry_date?: ?string}>  $lines
     * @param  array{received_on: string, reference?: ?string, supplier?: ?string, note?: ?string}  $header
     */
    public function handle(array $header, array $lines, User $user, ?UploadedFile $file = null): StockReceipt
    {
        if ($lines === []) {
            throw new DomainException('Add at least one product with units.');
        }
        MonthLock::assertOpen($header['received_on'], 'its stock');

        $receipt = DB::transaction(function () use ($header, $lines, $user, $file) {
            if (filled($header['new_supplier'] ?? null)) {
                $header['supplier_account_id'] = CreateSupplier::run(['name' => $header['new_supplier']])->id;
            }
            unset($header['new_supplier']);
            if (! empty($header['supplier_account_id'])) {
                $supplier = SupplierAccount::findOrFail($header['supplier_account_id']);
                if ($supplier->opening_on && $supplier->opening_on->gt(CarbonImmutable::parse($header['received_on']))) {
                    throw new DomainException('The receipt predates the supplier opening balance.');
                }
                foreach ($lines as $line) {
                    if (! PurchaseAmount::valid($line['units'], $line['unit_cost'])) {
                        throw new DomainException('Check each quantity and purchase rate. Use at most two decimal places and enter zero for free stock.');
                    }
                }
                $header['supplier'] = $supplier->name;
            }
            $receipt = StockReceipt::create($header + [
                'status' => StockReceiptStatus::Posted,
                'created_by' => $user->id,
                'original_name' => $file?->getClientOriginalName(),
                'file_path' => $file?->store('stock-receipts'),
                'line_count' => count($lines),
                'total_units' => array_sum(array_column($lines, 'units')),
            ]);

            foreach ($lines as $line) {
                $receipt->movements()->create([
                    'product_id' => $line['product_id'],
                    'type' => StockMovementType::Purchase,
                    'units' => $line['units'],
                    'unit_cost' => $line['unit_cost'],
                    'batch_number' => $line['batch_number'] ?? null,
                    'expiry_date' => $line['expiry_date'] ?? null,
                    'moved_on' => $header['received_on'],
                    'note' => 'Stock receipt'.($header['reference'] ?? null ? ' '.$header['reference'] : ''),
                ]);
            }

            return $receipt;
        });

        $this->log('Received stock', 'Receipt #'.$receipt->id.($receipt->reference ? " ({$receipt->reference})" : '').': '.count($lines).' products, '.fmt_num($receipt->total_units).' units'.($receipt->original_name ? " from {$receipt->original_name}" : ''));

        return $receipt;
    }
}
