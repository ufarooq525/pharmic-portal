<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ledger\Models\SupplierAccount;
use App\Modules\Sales\Models\StockReceipt;
use App\Modules\Sales\Support\MonthLock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 10:00:00');
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('is_owner', true))->firstOrFail());
    }

    private function receipt(?float $cost = 138): array
    {
        return ['received_on' => '2026-09-23', 'reference' => '18601', 'lines' => [
            ['product_id' => Product::firstOrFail()->id, 'units' => 3077, 'unit_cost' => $cost],
        ]];
    }

    public function test_purchases_payments_advances_and_period_openings_match_the_statement(): void
    {
        $this->get('/ledger/suppliers')->assertOk()->assertSee('Add supplier');
        $this->post('/ledger/suppliers', ['name' => 'Example factory', 'opening_on' => '2026-09-01', 'direction' => 'advance', 'opening_balance' => '437350'])->assertSessionHasNoErrors();
        $supplier = SupplierAccount::firstOrFail();
        $url = '/ledger/suppliers/'.$supplier->id;
        $this->post('/inventory/receipts', $this->receipt() + ['supplier_account_id' => $supplier->id])->assertSessionHasNoErrors();
        $this->get($url.'?period=2026-09')->assertOk()->assertSee('18601')->assertSee('424,626.00')->assertViewHas('closing', '(12,724.00)');
        $this->post($url.'/payments', ['paid_on' => '2026-10-10', 'amount' => '5.10'])->assertSessionHasNoErrors();
        $this->get($url.'?period=2026-10')->assertViewHas('opening', '(12,724.00)')->assertViewHas('closing', '(12,729.10)');
        $this->get($url.'?period=2026-09')->assertViewHas('closing', '(12,724.00)');
        $this->assertStringContainsString('18601', $this->get($url.'?from=2026-09-23&to=2026-09-23&export=1')->assertOk()->streamedContent());
        $this->assertDatabaseCount('payments', 0);
        $this->post('/inventory/receipts/'.StockReceipt::firstOrFail()->id.'/revert')->assertSessionHasNoErrors();
        $this->get($url.'?period=2026-09')->assertViewHas('closing', '(437,350.00)');
    }

    public function test_no_duplicate_stock_or_automatic_historical_link_and_month_protection(): void
    {
        $supplier = SupplierAccount::create(['name' => 'Factory']);
        $link = ['supplier_account_id' => $supplier->id];
        $this->post('/inventory/receipts', $this->receipt(null) + $link)->assertSessionHasErrors('receipt');
        $this->assertDatabaseCount('stock_receipts', 0);
        $this->post('/inventory/receipts', $this->receipt(105.10))->assertSessionHasNoErrors();
        $receipt = StockReceipt::firstOrFail();
        $this->assertNull($receipt->supplier_account_id);
        $url = '/inventory/receipts/'.$receipt->id.'/supplier';
        $this->post($url, $link)->assertSessionHasNoErrors();
        $this->post($url, $link)->assertSessionHasErrors('supplier_account_id');
        $this->assertCount(1, $receipt->movements);
        $this->get('/inventory/receipts')->assertOk()->assertSee('Linked');
        $this->post('/months/2026-10/close')->assertSessionHasNoErrors();
        MonthLock::forget();
        $this->post('/ledger/suppliers/'.$supplier->id.'/payments', ['paid_on' => '2026-10-12', 'amount' => 1])->assertSessionHasErrors();
        $this->assertDatabaseCount('supplier_payments', 0);
    }

    public function test_stock_receivers_can_link_without_access_to_supplier_balances(): void
    {
        $role = Role::create(['name' => 'Limited staff']);
        foreach (['stock.view', 'stock.receive', 'ledger.view', 'ledger.record'] as $permission) {
            $role->permissionRows()->create(['permission' => $permission]);
        }
        $this->actingAs(User::factory()->withRole($role)->create(['distributor_ids' => [1]]));
        $this->post('/inventory/receipts', $this->receipt() + ['new_supplier' => 'New factory'])->assertSessionHasNoErrors();
        $supplier = SupplierAccount::firstOrFail();
        $this->assertDatabaseHas('stock_receipts', ['supplier_account_id' => $supplier->id]);
        $this->get('/ledger/suppliers')->assertForbidden();
        $this->get('/ledger/suppliers/'.$supplier->id.'?export=1')->assertForbidden();
        $this->post('/ledger/suppliers/'.$supplier->id.'/payments', ['paid_on' => '2026-10-12', 'amount' => 1])->assertForbidden();
    }
}
