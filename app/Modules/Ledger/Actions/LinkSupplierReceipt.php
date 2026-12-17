<?php

namespace App\Modules\Ledger\Actions;

use App\Modules\Ledger\Models\SupplierAccount;
use App\Modules\Ledger\Support\PurchaseAmount;
use App\Modules\Sales\Models\StockReceipt;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Illuminate\Validation\ValidationException;

class LinkSupplierReceipt extends Action
{
    public function handle(StockReceipt $receipt, int $supplierId): void
    {
        $this->transaction(function () use ($receipt, $supplierId) {
            $receipt = StockReceipt::lockForUpdate()->findOrFail($receipt->id);
            MonthLock::assertOpen($receipt->received_on, 'supplier receipts');
            $supplier = SupplierAccount::findOrFail($supplierId);
            if (! $receipt->isPosted() || $receipt->supplier_account_id || ($supplier->opening_on && $receipt->received_on->lt($supplier->opening_on))) {
                throw ValidationException::withMessages(['supplier_account_id' => 'Select a posted, unlinked receipt on or after the opening date.']);
            }
            $items = $receipt->movements()->get();
            if ($items->isEmpty() || $items->count() !== (int) $receipt->line_count || $items->contains(fn ($item) => ! PurchaseAmount::valid($item->units, $item->unit_cost))) {
                throw ValidationException::withMessages(['supplier_account_id' => 'Every product needs its saved purchase rate before linking.']);
            }
            $receipt->update(['supplier_account_id' => $supplier->id]);
            $this->log('Linked supplier receipt', $supplier->name.' · Receipt #'.$receipt->id);
        });
    }
}
